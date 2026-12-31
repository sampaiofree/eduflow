<?php

use App\Filament\Pages\MyLicenses;
use App\Jobs\CopyLicensedCourse;
use App\Jobs\SendEnrollmentNotice;
use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\SchoolStorageSetting;
use App\Models\User;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\EnrollmentWebhookSettings;
use App\Services\EnrollmentWriter;
use App\Services\LicenseBalance;
use App\Services\LicenseImport;
use App\Services\LicensingOfferWriter;
use App\Services\PaymentOfferWriter;
use App\Services\SchoolCapabilities;
use App\Services\SchoolStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('the current two-course partner journey requires acquired rights, private storage and a support or delivery channel', function (): void {
    config([
        'eduflow.licensing.legacy_test_mode' => false,
        'eduflow.licensing.enabled' => true,
        'eduflow.licensing.sales_enabled' => true,
        'eduflow.licensing.imports_enabled' => true,
        'eduflow.licensing.enrollments_enabled' => true,
        'eduflow.licensing.paid_provider_verified' => false,
    ]);
    fakeSchoolStorage(false);
    Http::preventStrayRequests();
    Queue::fake();
    $official = School::factory()->create(['licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    SchoolStorageSetting::factory()->for($official)->create();
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $partner = School::factory()->create(['name' => 'Escola Piloto Fictícia', 'integrations_access' => true]);
    $admin = User::factory()->hasAttached($partner)->create();
    $this->actingAs(User::factory()->create(['is_superadmin' => true]))->withSession(['school_context_id' => $official->id]);

    $administration = Course::factory()->for($official)->create(['title' => 'Auxiliar Administrativo']);
    $material = Content::factory()->for($administration)->create(['access_level' => 'paid', 'material_format' => 'images']);
    ContentPage::factory()->for($material)->create();
    $material->update(['status' => 'published']);
    $computing = Course::factory()->for($official)->create(['title' => 'Informática']);
    Content::factory()->for($computing)->freeVideo()->create(['access_level' => 'paid']);
    Plan::factory()->for($computing)->active()->create(['name' => 'Básico da origem']);
    $offers = app(LicensingOfferWriter::class);
    $administrationOffer = $offers->save($administration, ['headline' => 'Auxiliar Administrativo', 'selection_mode' => 'all']);
    $computingOffer = $offers->save($computing, ['headline' => 'Informática', 'selection_mode' => 'all']);
    foreach ([$administrationOffer, $computingOffer] as $offer) {
        $offers->savePackage($offer, ['label' => 'Pacote de referência', 'quantity' => 10, 'is_free' => true, 'price_cents' => 0, 'enabled' => true]);
        $offers->publish($offer, true);
    }

    $this->actingAs($admin)->withSession(['school_context_id' => $partner->id]);
    setAdminPanel();
    Livewire::test(MyLicenses::class)->assertOk()->assertSee('Auxiliar Administrativo')->assertSee('Informática')
        ->assertSee('Ver oferta')->assertDontSee('Criar curso completo')->assertSee('Configurar armazenamento')->assertSee('Configurar envio');
    $this->assertDatabaseCount('school_licenses', 0);
    Livewire::test(MyLicenses::class)->call('createFull', $administrationOffer->id)->assertNotFound();
    expect($partner->courses()->count())->toBe(0);

    $administrationLicense = SchoolLicense::factory()->create(['offer_id' => $administrationOffer->id, 'licensee_school_id' => $partner->id]);
    $computingLicense = SchoolLicense::factory()->create(['offer_id' => $computingOffer->id, 'licensee_school_id' => $partner->id]);
    $importer = app(LicenseImport::class);
    $materialImport = $importer->prepare($administrationLicense, 'partner-material');
    $videoImport = $importer->prepare($computingLicense, 'partner-video');
    expect($importer->prepare($computingLicense, 'partner-video'))->toBe($videoImport);
    $importer->run($materialImport);
    $importer->run($videoImport);

    $this->assertDatabaseHas('licensing_imports', ['id' => $materialImport, 'state' => 'failed', 'failure_code' => 'storage_required']);
    $this->assertDatabaseHas('licensing_imports', ['id' => $videoImport, 'state' => 'complete']);
    $materialDraft = Course::findOrFail(DB::table('licensing_imports')->find($materialImport)->course_id);
    $videoDraft = Course::findOrFail(DB::table('licensing_imports')->find($videoImport)->course_id);
    expect($materialDraft->licensing_import_pending)->toBeTrue();
    expect($materialDraft->contents()->count())->toBe(0);
    expect($videoDraft->status)->toBe('draft');
    expect($videoDraft->plans()->count())->toBe(0);
    expect($partner->courses()->count())->toBe(2);
    $this->assertDatabaseCount('license_credit_units', 0);
    $this->assertDatabaseCount('licensing_orders', 0);
    Queue::assertPushed(CopyLicensedCourse::class, 2);

    $editor = app(CourseRecordWriter::class);
    $plan = $editor->save($videoDraft, Plan::class, ['name' => 'Básico', 'price_cents' => 4900, 'checkout_url' => 'https://checkout.example.test/basico', 'status' => 'active', 'delivery_info' => 'Acesso concedido pela escola']);
    $editor->updateContentPlans($videoDraft, $videoDraft->contents()->pluck('id')->all(), [$plan->id]);
    $publishing = app(CoursePublishing::class);
    expect(fn () => $publishing->publish($videoDraft))->toThrow(ValidationException::class, SchoolStorage::SETUP_REQUIRED);
    $this->get(route('public.course', [$partner->slug, $videoDraft->slug]))->assertNotFound();

    $webhooks = app(EnrollmentWebhookSettings::class);
    $webhook = $webhooks->create($partner, 'Kavoo');
    $payload = [
        'customer' => ['name' => 'Aluno Fictício', 'email' => 'aluno@example.test', 'phone' => '+5527999999999'],
        'status' => ['code' => 'SALE_APPROVED'], 'transaction' => ['code' => 'synthetic-transaction'],
        'items' => [['product_id' => '123', 'offer_id' => '456', 'type' => 'main']], 'links' => ['checkout' => null],
    ];
    $webhooks->startTest($webhook);
    $this->postJson(route('api.enrollment-webhooks.store', ['key' => $webhook->key]), $payload)->assertOk()->assertJsonPath('test', true);
    $fields = $webhooks->analyze($webhook, 'partner-sample', json_encode($payload, JSON_THROW_ON_ERROR));
    $mapping = ['name' => ['customer', 'name'], 'email' => ['customer', 'email'], 'whatsapp' => ['customer', 'phone'], 'external_offer_id' => ['items', ['wildcard' => true], 'offer_id'], 'external_product_id' => ['items', ['wildcard' => true], 'product_id'], 'external_reference' => ['transaction', 'code']];
    $selection = [];
    foreach ($mapping as $field => $segments) {
        $selection[$field] = array_key_first(array_filter($fields, fn (array $entry): bool => $entry['segments'] === $segments));
    }
    $webhooks->save($webhook, $webhook->name, $selection, 'partner-sample');
    expect($webhook->fresh()->mapping)->toBe($mapping);
    $offerLink = ['payment_platform' => 'Kavoo', 'external_product_id' => '123', 'external_offer_id' => '456', 'course_id' => $videoDraft->id, 'plan_id' => $plan->id];
    expect(fn () => app(PaymentOfferWriter::class)->save($partner, $offerLink))->toThrow(ValidationException::class, 'Selecione um plano ativo de um curso publicado desta escola.');
    expect(fn () => $webhooks->activate($webhook, true))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('payment_offer_mappings', 0);
    $this->assertDatabaseCount('enrollments', 0);
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('enrollment_webhook_purchases', 0);
    Queue::assertNotPushed(SendEnrollmentNotice::class);

    SchoolStorageSetting::factory()->for($partner)->create();
    configureSchoolCertificate($videoDraft->school);
    expect(fn () => $publishing->publish($videoDraft))->toThrow(ValidationException::class, 'Cadastre o WhatsApp de suporte');
    $partner->update(['whatsapp' => '5511999991234']);
    $partner->forceFill(['whatsapp_verified_at' => now()])->save();
    $publishing->publish($videoDraft);
    $this->get(route('public.course', [$partner->slug, $videoDraft->slug]))->assertOk();
    expect($materialDraft->fresh()->status)->toBe('draft');
    grantTestCredits($computingLicense, 10);
    $enrollments = app(EnrollmentWriter::class);
    $student = ['name' => 'Aluno Manual Fictício', 'email' => 'manual@example.test', 'whatsapp' => '+5527999999001', 'course_id' => $videoDraft->id, 'plan_id' => $plan->id, 'command_id' => 'partner-manual'];
    $partner->update(['whatsapp' => null]);
    $this->get(route('public.course', [$partner->slug, $videoDraft->slug]))->assertNotFound();
    expect(fn () => $enrollments->create($admin, $student))->toThrow(ValidationException::class, 'Cadastre o WhatsApp de suporte da escola antes de matricular.');
    $partner->update(['whatsapp' => '5511999991234']);
    $partner->forceFill(['whatsapp_verified_at' => now()])->save();
    expect(app(LicenseBalance::class)->balance($computingLicense))->toBe(10);
    expect(app(LicenseBalance::class)->balance($administrationLicense))->toBe(0);
    $this->assertDatabaseCount('enrollments', 0);
    $this->assertDatabaseCount('license_credit_uses', 0);
    Queue::assertNotPushed(SendEnrollmentNotice::class);

    app(PaymentOfferWriter::class)->save($partner, $offerLink);
    $webhooks->activate($webhook, true);
    expect($webhook->fresh()->enabled)->toBeTrue();

    // Characterize the universal webhook's current reliance on the sender to filter approved events.
    $payload['status']['code'] = 'SYNTHETIC_PENDING';
    $url = route('api.enrollment-webhooks.store', ['key' => $webhook->key]);
    $this->postJson($url, $payload)->assertCreated()->assertJsonPath('created', true);
    $this->postJson($url, $payload)->assertOk()->assertJsonPath('created', false);
    $this->assertDatabaseCount('enrollments', 1);
    $this->assertDatabaseCount('license_credit_uses', 1);
    expect(app(LicenseBalance::class)->balance($computingLicense))->toBe(9);
    Queue::assertNotPushed(SendEnrollmentNotice::class);
    Http::assertNothingSent();
});
