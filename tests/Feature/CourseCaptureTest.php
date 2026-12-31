<?php

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Widgets\CourseAnalytics;
use App\Jobs\SendMetaLead;
use App\Models\Content;
use App\Models\Course;
use App\Models\Lead;
use App\Models\Plan;
use App\Models\User;
use App\Services\CoursePublishing;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;

function captureRoute(Course $course, string $route, array $parameters = []): string
{
    return route('public.'.$route, ['school' => $course->school->slug, 'course' => $course->slug] + $parameters);
}

test('capture prioritizes registration while keeping plans public and remembers the school', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->school->update(['privacy_url' => 'https://example.test/privacidade']);
    $course->update(['capture_enabled' => true]);
    $pdf = Content::factory()->for($course)->freeVisual()->create(['title' => 'Apostila reservada']);
    $pdf->update(['access_level' => 'registered']);
    Content::factory()->for($course)->freeVisual()->create(['access_level' => 'registered']);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered', 'status' => 'draft']);
    $plan = Plan::factory()->for($course)->active()->create(['name' => 'Oferta reservada']);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);

    $list = captureRoute($course, 'course', ['tab' => 'apostilas']);
    $reader = captureRoute($course, 'course', ['tab' => 'apostilas', 'content' => $pdf->id]);
    $asset = visualPageUrl($course, $pdf, $pdf->pages()->sole());
    $checkout = captureRoute($course, 'checkout', ['plan' => $plan->id]);
    $this->get($list)->assertOk()->assertSee('Apostila reservada')->assertDontSee('Oferta reservada')
        ->assertDontSee('Liberado pelo cadastro')->assertDontSee('data-course-tab="planos"', false);
    $this->get($reader)->assertOk()->assertDontSee('imageReader', false);
    $this->getJson($asset)->assertNotFound();
    $this->get($asset.'&download=1', ['Range' => 'bytes=0-7'])->assertNotFound();
    $this->get(captureRoute($course, 'course', ['tab' => 'planos']))->assertOk()->assertSee('Oferta reservada')
        ->assertSee($checkout)->assertDontSee('data-course-tab="planos"', false);
    $this->get($checkout)->assertRedirect($plan->checkout_url);
    $registration = captureRoute($course, 'registration.store');
    $this->postJson($registration, ['name' => 'Visitante', 'whatsapp' => '0000', 'commercial_contact_allowed' => true])->assertUnprocessable()->assertJsonValidationErrors('whatsapp');
    $this->postJson($registration, ['name' => 'Visitante', 'whatsapp' => '(62) 999577-2922', 'commercial_contact_allowed' => true])->assertUnprocessable()->assertJsonValidationErrors('whatsapp');
    $response = $this->postJson($registration, ['name' => 'Primeira pessoa', 'whatsapp' => '(62) 9577-2922', 'commercial_contact_allowed' => true])
        ->assertOk()->assertJsonPath('unlocked.pdf', 2)->assertJsonPath('unlocked.video', 0);
    $duplicate = $this->postJson($registration, ['name' => 'Outro nome', 'whatsapp' => '+55 62 9577-2922', 'commercial_contact_allowed' => true])->assertOk();
    expect($duplicate->json())->toBe($response->json());
    $this->assertDatabaseCount('leads', 1);
    $this->assertDatabaseHas('leads', ['name' => 'Primeira pessoa', 'whatsapp_normalized' => '556295772922', 'commercial_contact_allowed' => true]);

    $cookieName = 'eduflow_access_'.$course->school_id;
    $cookie = $response->getCookie($cookieName);
    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->getPath())->toBe('/'.$course->school->slug.'/');
    $this->withCookie($cookieName, $cookie->getValue());
    $this->get($list)->assertOk()->assertSee('Liberado pelo cadastro')->assertSee('data-course-tab="planos"', false);
    $this->get($reader)->assertOk()->assertSee('imageReader', false);
    $this->get($asset, ['Range' => 'bytes=0-7'])->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->get($checkout.'?utm_source=campanha')->assertRedirect('https://checkout.example.test/offer?fixed=one&utm_source=campanha#payment');

    $otherCourse = Course::factory()->for($course->school)->create(['status' => 'published']);
    Plan::factory()->for($otherCourse)->active()->create();
    $this->get(captureRoute($otherCourse, 'course', ['tab' => 'planos']))->assertOk();
    $this->assertDatabaseHas('lead_course_interests', ['course_id' => $otherCourse->id, 'lead_id' => Lead::sole()->id]);
    $secondSchoolCourse = Course::factory()->create(['capture_enabled' => true, 'status' => 'published']);
    $secondPdf = Content::factory()->for($secondSchoolCourse)->freeVisual()->create();
    $secondPdf->update(['access_level' => 'registered']);
    $this->get(visualPageUrl($secondSchoolCourse, $secondPdf, $secondPdf->pages()->sole()))->assertNotFound();

    DB::table('lead_access_tokens')->update(['revoked_at' => now()]);
    $this->get($asset)->assertNotFound();
});

test('hybrid shows checkout with reserved materials and publication accepts the internal privacy policy', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['capture_enabled' => true, 'offers_visibility' => 'immediate']);
    $plan = Plan::factory()->for($course)->active()->create();
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);

    $pdf = Content::factory()->for($course)->freeVisual()->create();
    $pdf->update(['access_level' => 'registered']);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $checkout = captureRoute($course, 'checkout', ['plan' => $plan->id]);
    $asset = visualPageUrl($course, $pdf, $pdf->pages()->sole());
    $this->get($checkout)->assertRedirect($plan->checkout_url);
    $this->get($asset)->assertNotFound();
    $course->update(['capture_enabled' => false]);
    $this->get($asset)->assertOk();
});

test('public plans record visits and checkout clicks before registration', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['capture_enabled' => true, 'offers_visibility' => 'after_register']);
    Content::factory()->for($course)->freeVisual()->create(['access_level' => 'registered']);
    $plan = Plan::factory()->for($course)->active()->create();
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);

    $this->get(captureRoute($course, 'course', ['tab' => 'planos']))->assertOk()
        ->assertSee('href="'.captureRoute($course, 'checkout', ['plan' => $plan->id]).'"', false);

    foreach (['plans_view', 'checkout_click'] as $eventType) {
        $this->postJson(captureRoute($course, 'tracking.store'), [
            'session' => (string) Str::uuid(), 'event_id' => (string) Str::uuid(),
            'event_type' => $eventType, 'subject' => $plan->id,
        ])->assertNoContent();
        $this->assertDatabaseHas('analytics_events', ['event_type' => $eventType, 'course_id' => $course->id]);
    }
});

test('the public plans page remains accessible without active plans', function (): void {
    $course = Course::factory()->create(['status' => 'published', 'capture_enabled' => true]);
    $plans = captureRoute($course, 'course', ['tab' => 'planos']);
    $this->get($plans)->assertOk()->assertSeeText('Este curso ainda não tem planos disponíveis.');

    $inactive = Plan::factory()->for($course)->create(['name' => 'Plano inativo', 'checkout_url' => 'https://checkout.example.test/inativo']);

    $this->get($plans)->assertOk()->assertDontSee('Plano inativo');
    $this->get(captureRoute($course, 'checkout', ['plan' => $inactive->id]))->assertNotFound();
});

test('tracking waits for the configured choice and Meta receives only new lead jobs', function (): void {
    Queue::fake();
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->school->update([
        'privacy_url' => 'https://example.test/privacidade', 'tracking_requires_consent' => true,
        'meta_pixel_id' => '123456789', 'meta_access_token' => 'fake-token',
    ]);
    $course->update(['capture_enabled' => true]);
    $pdf = Content::factory()->for($course)->freeVisual()->create();
    $pdf->update(['access_level' => 'registered']);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    $page = captureRoute($course, 'course', ['tab' => 'apostilas']);
    $event = ['session' => (string) Str::uuid(), 'event_id' => (string) Str::uuid(), 'event_type' => 'page_view'];
    $this->get($page)->assertDontSee('name="meta-pixel-id"', false);
    $this->postJson(captureRoute($course, 'tracking.store'), $event)->assertNoContent();
    $this->assertDatabaseCount('analytics_events', 0);
    $preference = 'eduflow_tracking_'.$course->school_id;
    $this->postJson(captureRoute($course, 'tracking.preference'), ['preference' => 'yes'])->assertNoContent()->assertCookie($preference, 'yes');
    $this->withCredentials()->withCookie($preference, 'yes')->get($page)->assertSee('name="meta-pixel-id" content="123456789"', false);
    $this->postJson(captureRoute($course, 'tracking.store'), $event)->assertNoContent();
    $this->postJson(captureRoute($course, 'tracking.store'), $event)->assertNoContent();
    $this->assertDatabaseCount('analytics_events', 1);
    $request = ['name' => 'Visitante', 'whatsapp' => '11999999999', 'commercial_contact_allowed' => true, 'session' => $event['session']];
    $this->postJson(captureRoute($course, 'registration.store'), $request)->assertOk();
    $this->postJson(captureRoute($course, 'registration.store'), $request)->assertOk();
    Queue::assertPushed(SendMetaLead::class, 1);
});

test('campaign links survive the pending tracking choice and attribution respects the decision', function (string $preference): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->school->update([
        'privacy_url' => 'https://example.test/privacidade', 'tracking_requires_consent' => true,
    ]);
    $course->update(['capture_enabled' => true]);
    Content::factory()->for($course)->freeVisual()->create();
    $reservedVideo = Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    $plan = Plan::factory()->for($course)->active()->create([
        'checkout_url' => 'https://checkout.example.test/offer?utm_medium=fixo#payment',
    ]);
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);

    $campaign = ['utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'piloto'];
    $landing = captureRoute($course, 'course', $campaign + ['utm_term' => ['invalid'], 'discard' => 'value']);
    $pdfs = captureRoute($course, 'course', ['tab' => 'apostilas'] + $campaign);
    $lessons = captureRoute($course, 'course', ['tab' => 'aulas'] + $campaign);
    $this->get($landing)->assertOk()->assertSee('data-presentation="vitrine"', false);
    $this->get($pdfs)->assertOk()->assertSee(e($lessons), false);
    $this->get($lessons)->assertOk()->assertSee('Recusar');
    $this->assertDatabaseCount('analytics_events', 0);

    $cookie = 'eduflow_tracking_'.$course->school_id;
    $this->postJson(captureRoute($course, 'tracking.preference'), ['preference' => $preference])
        ->assertNoContent()->assertCookie($cookie, $preference);
    $this->withCredentials()->withCookie($cookie, $preference);
    $trackingAllowed = $preference === 'yes';
    $this->get($lessons)->assertOk()->assertSee(e($trackingAllowed ? $pdfs : captureRoute($course, 'course', ['tab' => 'apostilas'])), false);

    $session = (string) Str::uuid();
    $this->postJson(captureRoute($course, 'tracking.store'), $campaign + [
        'session' => $session, 'event_id' => (string) Str::uuid(), 'event_type' => 'page_view',
    ])->assertNoContent();
    $registration = $this->postJson(captureRoute($course, 'registration.store'), $campaign + [
        'name' => 'Visitante de teste', 'whatsapp' => '+1 202 555 0114', 'commercial_contact_allowed' => true, 'session' => $session,
    ])->assertOk()->assertJsonPath('unlocked.pdf', 0)->assertJsonPath('unlocked.video', 1);
    expect(Lead::sole()->attribution)->toBe($trackingAllowed ? $campaign : []);
    $this->assertDatabaseCount('analytics_events', $trackingAllowed ? 2 : 0);

    $accessCookie = 'eduflow_access_'.$course->school_id;
    $this->withCookie($accessCookie, $registration->getCookie($accessCookie)->getValue());
    $this->get(captureRoute($course, 'course', ['tab' => 'aulas', 'content' => $reservedVideo->id]))->assertOk()
        ->assertSee('data-youtube-lesson-player', false);
    $this->get(captureRoute($course, 'checkout', ['plan' => $plan->id] + $campaign))->assertRedirect($trackingAllowed
        ? 'https://checkout.example.test/offer?utm_medium=fixo&utm_source=newsletter&utm_campaign=piloto#payment'
        : $plan->checkout_url);
})->with(['yes', 'no']);

test('the lead table and analytics dashboard use the selected school', function (): void {
    [$course] = managedCourse();
    $other = Course::factory()->create();
    foreach ([$course, $other] as $record) {
        Lead::create(['school_id' => $record->school_id, 'first_course_id' => $record->id,
            'name' => $record->id === $course->id ? '=Primeiro Lead' : 'Lead de outra escola',
            'whatsapp_normalized' => '5511999999999', 'commercial_contact_allowed' => false,
            'notice_version' => 'v1', 'consent_recorded_at' => now(), 'last_seen_at' => now()]);
    }
    $admin = User::factory()->create();
    $admin->schools()->attach($course->school_id);
    $this->actingAs($admin);
    setAdminPanel();
    Livewire::test(ListLeads::class)->assertSee('=Primeiro Lead')->assertDontSee('Lead de outra escola')
        ->assertDontSee('Abrir WhatsApp')->callAction(TestAction::make('csv')->table())->assertFileDownloaded('leads.csv');
    Livewire::test(CourseAnalytics::class)->assertSee($course->title)->assertDontSee($other->title);
});

test('Meta lead delivery uses the effective credential and omits registration data', function (): void {
    Http::fake([
        'https://graph.facebook.com/*' => Http::response(['events_received' => 1]),
    ]);
    [$course] = managedCourse();
    $course->school->update(['meta_pixel_id' => '123456789', 'meta_access_token' => 'school-token']);
    $course->update(['meta_pixel_id' => '987654321', 'meta_access_token' => 'override-token']);
    $eventId = (string) Str::uuid();
    $job = new SendMetaLead($course->id, '987654321', $eventId, now()->timestamp, ['client_user_agent' => 'Browser']);
    $job->handle();

    Http::assertSent(function (Request $request) use ($eventId): bool {
        $event = $request['data'][0];

        return str_ends_with($request->url(), '/987654321/events')
            && $request->hasHeader('Authorization', 'Bearer override-token')
            && $event['event_name'] === 'Lead'
            && $event['event_id'] === $eventId
            && $event['user_data'] === ['client_user_agent' => 'Browser'];
    });
});

test('course preview simulates both access states and capture can be saved in the editor', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->school->update(['privacy_url' => 'https://example.test/privacidade']);
    $pdf = Content::factory()->for($course)->freeVisual()->create();
    $pdf->update(['access_level' => 'registered']);
    Plan::factory()->for($course)->active()->create();
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    setAdminPanel();
    $unlockedLabel = 'Seu acesso foi liberado';
    Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm([
            'capture_enabled' => true,
            'offers_visibility' => 'after_register',
            'conversion_texts' => ['unlocked' => $unlockedLabel],
        ])
        ->call('save')->assertHasNoFormErrors();

    $previewList = route('preview.course', ['course' => $course, 'tab' => 'apostilas']);
    $this->get($previewList)->assertOk()->assertDontSee($unlockedLabel);
    $this->get($previewList.'?acesso=registrado')->assertOk()->assertSee($unlockedLabel);
    $preview = route('preview.course', ['course' => $course, 'tab' => 'apostilas', 'content' => $pdf->id]);
    $this->get($preview)->assertOk()->assertSee('Antes do cadastro')->assertDontSee('imageReader', false);
    $this->get($preview.'?acesso=registrado')->assertOk()->assertSee('imageReader', false);
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('analytics_events', 0);
});

test('an optional registration bar headline is saved, escaped and removable', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->school->update(['privacy_url' => 'https://example.test/privacidade']);
    $course->update(['capture_enabled' => true]);
    Content::factory()->for($course)->freeVideo()->create(['access_level' => 'registered']);
    Plan::factory()->for($course)->active()->create();
    configureSchoolCertificate($course->school);
    app(CoursePublishing::class)->publish($course);
    setAdminPanel();

    $public = captureRoute($course, 'course', ['tab' => 'aulas']);
    $preview = route('preview.course', ['course' => $course, 'tab' => 'aulas']);
    $headline = '<b>Acesse os materiais extras</b>';
    $editor = Livewire::test(EditCourse::class, ['record' => $course->id])
        ->fillForm(['conversion_texts' => ['bar_headline' => $headline]])
        ->call('save')->assertHasNoFormErrors();

    expect($course->fresh()->conversionText('bar_headline'))->toBe($headline);
    foreach ([$public, $preview] as $url) {
        $this->get($url)->assertOk()->assertSee(e($headline), false)->assertDontSee($headline, false);
    }
    $this->get($preview.'?acesso=registrado')->assertOk()->assertDontSee(e($headline), false);

    $editor->fillForm(['conversion_texts' => ['bar_headline' => str_repeat('á', 81)]])
        ->call('save')->assertHasFormErrors(['conversion_texts.bar_headline' => 'max']);
    expect($course->fresh()->conversionText('bar_headline'))->toBe($headline);

    $editor->fillForm(['conversion_texts' => ['bar_headline' => '']])
        ->call('save')->assertHasNoFormErrors();
    expect($course->fresh()->conversionText('bar_headline'))->toBe('');
    foreach ([$public, $preview] as $url) {
        $this->get($url)->assertOk()->assertSee('Liberar materiais')->assertDontSee(e($headline), false);
    }
});

test('registration rejects missing or declined WhatsApp authorization', function (array $authorization): void {
    $course = Course::factory()->create(['status' => 'published', 'capture_enabled' => true]);

    $this->postJson(captureRoute($course, 'registration.store'), [
        'name' => 'Visitante', 'whatsapp' => '11999999999',
    ] + $authorization)->assertUnprocessable()
        ->assertJsonPath('errors.commercial_contact_allowed.0', 'Autorize a escola a enviar ofertas pelo WhatsApp para se inscrever.');

    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('lead_access_tokens', 0);
    $this->assertDatabaseCount('analytics_events', 0);
})->with([
    'missing' => [[]],
    'declined' => [['commercial_contact_allowed' => false]],
]);
