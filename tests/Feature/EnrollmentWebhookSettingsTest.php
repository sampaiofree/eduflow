<?php

use App\Filament\Resources\Schools\Pages\EditEnrollmentWebhook;
use App\Filament\Resources\Schools\Pages\ManageEnrollmentWebhooks;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentWebhook;
use App\Models\PaymentOfferMapping;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\CourseRecordWriter;
use App\Services\EnrollmentWebhookSettings;
use App\Services\PaymentOfferWriter;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

function webhookConfigurationFixture(): array
{
    setAdminPanel();
    $school = School::factory()->create();
    $admin = User::factory()->hasAttached($school)->create();
    test()->actingAs($admin);
    $course = Course::factory()->create(['school_id' => $school->id, 'status' => 'published']);
    $plan = Plan::factory()->active()->create(['course_id' => $course->id]);
    $webhook = app(EnrollmentWebhookSettings::class)->create($school, 'Hotmart — Cursos');
    $webhook->forceFill(['identification_strategy' => 'offer_only'])->save();

    return [$school, $admin, $course, $plan, $webhook];
}

function webhookConfigurationJson(): string
{
    return '{"buyer":{"name":"Maria Silva","email":"maria@example.test","phone":"5527999999999"},"offer":{"code":"def456"}}';
}

test('the administrator can create independent webhooks and open their configuration without serialized secrets', function (): void {
    [$school, , , , $webhook] = webhookConfigurationFixture();
    $this->get(route('filament.admin.resources.schools.webhooks', ['record' => $school]))->assertOk()->assertSee('Ofertas vinculadas')->assertDontSee($webhook->key);
    Livewire::test(ManageEnrollmentWebhooks::class, ['record' => $school->id])->callAction('createWebhook', ['name' => 'Kiwify'])
        ->assertHasNoErrors()->assertRedirect();
    $this->assertDatabaseCount('enrollment_webhooks', 2);
    $other = EnrollmentWebhook::where('name', 'Kiwify')->sole();
    expect($other->key)->not->toBe($webhook->key);
    expect($webhook->getRawOriginal('key'))->not->toContain($webhook->key);
    expect($webhook->toArray())->not->toHaveKeys(['key', 'key_hash']);
    Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id])
        ->assertSee('Mapeamento dos campos')->assertDontSee($webhook->key)->assertDontSee('maria@example.test');
});

test('the webhook table displays a compact copy label and copies the complete URL', function (): void {
    [$school, , , , $webhook] = webhookConfigurationFixture();
    config(['app.url' => 'https://canonical.example.test']);

    Livewire::test(ManageEnrollmentWebhooks::class, ['record' => $school->id])
        ->assertSee('Copiar URL')
        ->assertSee('Editar')
        ->assertSee('Excluir')
        ->assertDontSee('%E2%80%A2')
        ->assertDontSee($webhook->key)
        ->callAction(TestAction::make('copyWebhookUrl')->table($webhook))
        ->assertDispatched('copy-enrollment-webhook-url', url: 'https://canonical.example.test/api/v1/webhooks/enrollment/'.$webhook->key);
});

test('pasting JSON proposes four fields and saves only the confirmed segment paths', function (): void {
    Queue::fake();
    [$school, , , , $webhook] = webhookConfigurationFixture();
    $page = Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id])
        ->call('analyzePayload', webhookConfigurationJson())->assertHasNoErrors()->assertReturned(true)
        ->assertDontSee('Maria Silva')->assertDontSee('5527999999999')->assertDontSee('maria@example.test')
        ->call('save')->assertHasNoErrors()->assertNotified('Webhook salvo');
    expect($webhook->fresh()->mapping)->toBe(['name' => ['buyer', 'name'], 'email' => ['buyer', 'email'], 'whatsapp' => ['buyer', 'phone'], 'external_offer_id' => ['offer', 'code']]);
    expect($webhook->fresh()->enabled)->toBeFalse();
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('enrollments', 0);
    Queue::assertNothingPushed();
    $page->set('name', 'Novo nome')->call('save')->assertHasNoErrors();
    expect($webhook->fresh()->name)->toBe('Novo nome');
});

test('invalid or expired samples cannot validate configuration', function (): void {
    [$school, , , , $webhook] = webhookConfigurationFixture();
    $page = Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id]);
    $page->call('analyzePayload', '{')->assertHasErrors('payload')->assertReturned(false);
    $page->call('analyzePayload', webhookConfigurationJson())->assertHasNoErrors();
    $this->travel(16)->minutes();
    $page->call('save')->assertHasErrors('mappingData.name');
    expect($webhook->fresh()->mapping)->toBeNull();
});

test('activation requires an interpreted sample, an available offer and explicit approved-event confirmation', function (): void {
    [$school, , $course, $plan, $webhook] = webhookConfigurationFixture();
    $settings = app(EnrollmentWebhookSettings::class);
    expect(fn () => $settings->activate($webhook, true))->toThrow(ValidationException::class);
    $page = Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id]);
    $page->call('analyzePayload', webhookConfigurationJson())->call('save')->assertHasNoErrors();
    expect(fn () => $settings->activate($webhook, true))->toThrow(ValidationException::class);
    app(PaymentOfferWriter::class)->save($school, ['external_offer_id' => 'def456', 'course_id' => $course->id, 'plan_id' => $plan->id]);
    expect(fn () => $settings->activate($webhook, false))->toThrow(ValidationException::class);
    $page->callAction('activate', ['approved_only' => true])->assertHasNoErrors();
    expect($webhook->fresh()->enabled)->toBeTrue();
    $page->call('analyzePayload', webhookConfigurationJson())->assertHasNoErrors();
    expect($webhook->fresh()->enabled)->toBeTrue();
    expect(fn () => $settings->startTest($webhook))->toThrow(ValidationException::class);
    $page->callAction('disable')->assertHasNoErrors()->callAction('receiveTest')->assertHasNoErrors();
    expect($webhook->fresh()->isTesting())->toBeTrue();
});

test('changing a saved mapping disables an active webhook until explicitly activated again', function (): void {
    [$school, , $course, $plan, $webhook] = webhookConfigurationFixture();
    PaymentOfferMapping::factory()->create(['plan_id' => $plan->id, 'school_id' => $school->id]);
    $page = Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id]);
    $page->call('analyzePayload', webhookConfigurationJson())->call('save')->callAction('activate', ['approved_only' => true])->assertHasNoErrors();
    $json = str_replace('"name":', '"full_name":', webhookConfigurationJson());
    $page->call('analyzePayload', $json)->assertHasNoErrors()->call('save')->assertHasNoErrors();
    expect($webhook->fresh()->enabled)->toBeFalse();
    expect($webhook->fresh()->mapping['name'])->toBe(['buyer', 'full_name']);
});

test('the real URL test and pasted JSON produce the same field choices without creating students', function (): void {
    Queue::fake();
    [$school, , , , $webhook] = webhookConfigurationFixture();
    $page = Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id]);
    $page->call('analyzePayload', webhookConfigurationJson())->assertHasNoErrors();
    $pasted = $page->get('fields');
    $page->callAction('receiveTest')->assertHasNoErrors();
    $this->call('POST', route('api.enrollment-webhooks.store', ['key' => $webhook->key]), [], [], [], ['CONTENT_TYPE' => 'application/json'], webhookConfigurationJson())->assertOk()->assertJsonPath('test', true);
    $page->call('refreshSample')->assertHasNoErrors();
    expect($page->get('fields'))->toBe($pasted);
    $this->assertDatabaseCount('enrollments', 0);
    Queue::assertNothingPushed();
});

test('rotating and deleting a webhook invalidate the URL and preserve enrollments', function (): void {
    [$school, , $course, $plan, $webhook] = webhookConfigurationFixture();
    $enrollment = Enrollment::factory()->create(['school_id' => $school->id, 'course_id' => $course->id, 'plan_id' => $plan->id, 'enrollment_webhook_id' => $webhook->id]);
    $oldUrl = route('api.enrollment-webhooks.store', ['key' => $webhook->key]);
    $page = Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id]);
    $page->callAction('rotateUrl')->assertHasNoErrors()->assertDispatched('enrollment-webhook-url-cleared');
    $this->postJson($oldUrl, [])->assertUnauthorized();
    expect($enrollment->fresh())->not->toBeNull();
    app(EnrollmentWebhookSettings::class)->delete($webhook->fresh());
    $this->postJson(route('api.enrollment-webhooks.store', ['key' => $webhook->fresh()->key]), [])->assertUnauthorized();
    expect($enrollment->fresh())->not->toBeNull();
});

test('a second webhook shares the school offer registry and cannot reveal foreign configuration', function (): void {
    [$school, $admin, $course, $plan, $webhook] = webhookConfigurationFixture();
    $other = School::factory()->create();
    $foreign = EnrollmentWebhook::factory()->create(['school_id' => $other->id]);
    $this->get(route('filament.admin.resources.schools.webhook', ['record' => $school, 'webhook' => $foreign]))->assertNotFound();
    $this->get(route('filament.admin.resources.schools.webhooks', ['record' => $other]))->assertNotFound();
    $admin->schools()->attach($other);
    session(['school_context_id' => $school->id]);
    $page = Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id]);
    session(['school_context_id' => $other->id]);
    $page->call('revealUrl')->assertForbidden();
    expect(fn () => app(PaymentOfferWriter::class)->save($school, ['external_offer_id' => 'foreign', 'course_id' => $course->id, 'plan_id' => $plan->id]))->toThrow(HttpException::class);
});

test('offer dialogs save and edit code-to-plan links and validate dependent course selections', function (): void {
    [$school, , $course, $plan] = webhookConfigurationFixture();
    $page = Livewire::test(ManageEnrollmentWebhooks::class, ['record' => $school->id]);
    $page->callAction('addOffer', ['payment_platform' => 'Hotmart', 'external_offer_id' => 'abc001', 'course_id' => $course->id, 'plan_id' => $plan->id])->assertHasNoErrors()->assertNotified('Oferta vinculada');
    $offer = PaymentOfferMapping::sole();
    expect($offer->payment_platform)->toBe('Hotmart');
    $page->assertSee('Hotmart');
    $page->callAction('editOffer', ['external_offer_id' => 'abc002', 'course_id' => $course->id, 'plan_id' => $plan->id], arguments: ['id' => $offer->id])->assertHasNoErrors();
    expect($offer->fresh()->external_offer_id)->toBe('abc002');
    $page->callAction('deleteOffer', arguments: ['id' => $offer->id])->assertHasNoErrors();
    $this->assertDatabaseCount('payment_offer_mappings', 0);
});

test('offer codes are unique within a school while multiple codes may target the same plan', function (): void {
    [$school, , $course, $plan] = webhookConfigurationFixture();
    $writer = app(PaymentOfferWriter::class);
    $input = ['external_offer_id' => 'Abc001', 'course_id' => $course->id, 'plan_id' => $plan->id];
    $writer->save($school, $input);
    expect(fn () => $writer->save($school, $input))->toThrow(ValidationException::class);
    $writer->save($school, array_replace($input, ['external_offer_id' => 'abc001']));
    $writer->save($school, array_replace($input, ['external_offer_id' => '00001']));
    $this->assertDatabaseCount('payment_offer_mappings', 3);
});

test('foreign, unpublished and inactive plans cannot be linked and foreign offers cannot be removed', function (): void {
    [$school, , $course, $plan] = webhookConfigurationFixture();
    $writer = app(PaymentOfferWriter::class);
    $foreign = Plan::factory()->active()->create();
    $input = ['external_offer_id' => 'x001', 'course_id' => $course->id, 'plan_id' => $plan->id];
    expect(fn () => $writer->save($school, array_replace($input, ['plan_id' => $foreign->id])))->toThrow(ValidationException::class);
    $plan->update(['status' => 'inactive']);
    expect(fn () => $writer->save($school, $input))->toThrow(ValidationException::class);
    $plan->update(['status' => 'active']);
    $course->update(['status' => 'draft']);
    expect(fn () => $writer->save($school, $input))->toThrow(ValidationException::class);
    $offer = PaymentOfferMapping::factory()->create(['plan_id' => $foreign->id]);
    expect(fn () => $writer->delete($school, $offer->id))->toThrow(ModelNotFoundException::class);
    expect($offer->fresh())->not->toBeNull();
});

test('a used offer cannot change its destination even after its mapping is deleted', function (): void {
    [$school, , $course, $plan, $webhook] = webhookConfigurationFixture();
    $writer = app(PaymentOfferWriter::class);
    $offer = $writer->save($school, ['external_offer_id' => 'used001', 'course_id' => $course->id, 'plan_id' => $plan->id]);
    Enrollment::factory()->create(['school_id' => $school->id, 'course_id' => $course->id, 'plan_id' => $plan->id, 'external_offer_id' => 'used001', 'enrollment_webhook_id' => $webhook->id]);
    $otherPlan = Plan::factory()->active()->create(['course_id' => $course->id]);
    $input = ['external_offer_id' => 'used001', 'course_id' => $course->id, 'plan_id' => $otherPlan->id];
    expect(fn () => $writer->save($school, $input, $offer->id))->toThrow(ValidationException::class);
    $writer->delete($school, $offer->id);
    expect(fn () => $writer->save($school, $input))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('enrollments', 1);
});

test('plans with offer mappings cannot be deleted', function (): void {
    [$school, , $course, $plan] = webhookConfigurationFixture();
    PaymentOfferMapping::factory()->create(['school_id' => $school->id, 'plan_id' => $plan->id]);
    expect(fn () => app(CourseRecordWriter::class)->delete($course, $plan))->toThrow(ValidationException::class);
    expect($plan->fresh())->not->toBeNull();
});

test('secret fields are excluded and sample HTML is escaped', function (): void {
    [$school, , , , $webhook] = webhookConfigurationFixture();
    $json = json_encode(['<script>alert(1)</script>' => 'value', 'buyer' => ['name' => 'Maria Silva', 'email' => 'maria@example.test', 'phone' => '5527999999999'], 'offer' => ['code' => 'def456'], 'password' => 'password-value', 'card_number' => '4111111111111111']);
    $page = Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id])->call('analyzePayload', $json)->assertHasNoErrors()
        ->assertDontSee('password-value')->assertDontSee('4111111111111111');
    expect(json_encode($page->get('fields')))->not->toContain('password-value', 'card_number', 'Maria Silva');
    expect($page->html())->not->toContain('<script>alert(1)</script>');
});

test('the copied URL uses the configured canonical domain and contains the complete key', function (): void {
    [$school, , , , $webhook] = webhookConfigurationFixture();
    config(['app.url' => 'https://canonical.example.test']);
    $page = Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id]);
    $page->call('revealUrl')->assertReturned('https://canonical.example.test/api/v1/webhooks/enrollment/'.$webhook->key)->assertDontSee($webhook->key);
});

test('the reference strategy is frozen once a webhook has registered an enrollment', function (): void {
    [$school, , $course, $plan, $webhook] = webhookConfigurationFixture();
    $page = Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id]);
    $page->call('analyzePayload', webhookConfigurationJson())->call('save')->assertHasNoErrors();
    Enrollment::factory()->create(['school_id' => $school->id, 'course_id' => $course->id, 'plan_id' => $plan->id, 'enrollment_webhook_id' => $webhook->id]);
    $json = str_replace('"offer":', '"sale":"Tx001","offer":', webhookConfigurationJson());
    $page->call('analyzePayload', $json)->assertHasNoErrors();
    $fields = $page->get('fields');
    $id = array_key_first(array_filter($fields, fn (array $field): bool => $field['segments'] === ['sale']));
    $page->set('mappingData.external_reference', $id)->call('save')->assertHasErrors('mappingData.external_reference');
    expect($webhook->fresh()->mapping)->not->toHaveKey('external_reference');
});
