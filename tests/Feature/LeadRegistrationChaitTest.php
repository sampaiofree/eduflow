<?php

use App\Exceptions\ChaitDeliveryException;
use App\Jobs\SendLeadRegistration;
use App\Models\Course;
use App\Models\Lead;
use App\Models\LeadCourseInterest;
use App\Models\School;
use App\Services\CourseAccess;
use App\Services\LeadRegistrationChaitDelivery;
use App\Services\SchoolIntegrationConnections;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

function registrationChaitCourse(bool $presentation = false): Course
{
    $school = School::factory()->create(['chait_enabled' => true]);

    return Course::factory()->for($school)->create(['status' => 'published', 'capture_enabled' => true, 'presentation_enabled' => $presentation]);
}

function registrationChaitData(): array
{
    return ['name' => 'Maria Silva', 'whatsapp' => '5527999999999', 'commercial_contact_allowed' => true];
}

function registrationChaitUrl(Course $course): string
{
    return route('public.registration.store', ['school' => $course->school->slug, 'course' => $course->slug]);
}

test('a valid form creates one encrypted event per lead and course in either presentation mode', function (bool $presentation): void {
    Queue::fake([SendLeadRegistration::class]);
    $course = registrationChaitCourse($presentation);
    $other = Course::factory()->for($course->school)->create(['status' => 'published', 'capture_enabled' => true, 'presentation_enabled' => $presentation]);

    $this->postJson(registrationChaitUrl($course), registrationChaitData())->assertOk();
    $this->postJson(registrationChaitUrl($course), registrationChaitData())->assertOk();
    $this->postJson(registrationChaitUrl($other), registrationChaitData())->assertOk();

    $this->assertDatabaseCount('leads', 1);
    expect(LeadCourseInterest::whereNotNull('registered_at')->count())->toBe(2);
    $interest = LeadCourseInterest::where('course_id', $course->id)->sole();
    $payload = json_decode(Crypt::decryptString($interest->delivery['chait']['payload']), true);
    expect($payload)->toHaveCount(8)->toMatchArray([
        'event' => 'lead.registered', 'lead_id' => $interest->lead_id,
        'name' => 'Maria Silva', 'whatsapp' => '5527999999999', 'school' => $course->school->name,
        'course' => $course->title,
        'course_url' => rtrim(config('app.url'), '/').'/'.$course->school->slug.'/'.$course->slug,
    ]);
    expect($interest->getRawOriginal('delivery'))->not->toContain('Maria Silva');
    Queue::assertPushed(SendLeadRegistration::class, 2);
})->with([false, true]);

test('a school cookie identifies the lead when another course form is submitted', function (): void {
    Queue::fake([SendLeadRegistration::class]);
    $course = registrationChaitCourse();
    $other = Course::factory()->for($course->school)->create(['status' => 'published', 'capture_enabled' => true]);
    $response = $this->postJson(registrationChaitUrl($course), registrationChaitData())->assertOk();
    $cookie = $response->getCookie(app(CourseAccess::class)->cookieName($course));
    $this->withCredentials()->withCookie($cookie->getName(), $cookie->getValue());

    $this->postJson(registrationChaitUrl($other), array_replace(registrationChaitData(), ['name' => 'Outra pessoa', 'whatsapp' => '5527988888888']))->assertOk();
    $this->postJson(registrationChaitUrl($other), registrationChaitData())->assertOk();

    $this->assertDatabaseCount('leads', 1);
    expect(LeadCourseInterest::where('course_id', $other->id)->sole()->lead_id)->toBe(Lead::sole()->id);
    Queue::assertPushed(SendLeadRegistration::class, 2);
});

test('visiting a different course only records interest without registration or webhook', function (): void {
    fakeSchoolStorage();
    Queue::fake([SendLeadRegistration::class]);
    $course = registrationChaitCourse();
    $other = Course::factory()->for($course->school)->create(['status' => 'published', 'capture_enabled' => true]);
    $response = $this->postJson(registrationChaitUrl($course), registrationChaitData())->assertOk();
    $cookie = $response->getCookie(app(CourseAccess::class)->cookieName($course));
    $this->withCredentials()->withCookie($cookie->getName(), $cookie->getValue());

    $this->get(route('public.course', ['school' => $other->school->slug, 'course' => $other->slug]))->assertOk();

    expect(LeadCourseInterest::where('course_id', $other->id)->sole()->registered_at)->toBeNull();
    Queue::assertPushed(SendLeadRegistration::class, 1);
});

test('invalid forms do not register or enqueue', function (array $invalid): void {
    Queue::fake([SendLeadRegistration::class]);
    $course = registrationChaitCourse();

    $this->postJson(registrationChaitUrl($course), array_replace(registrationChaitData(), $invalid))->assertUnprocessable();

    $this->assertDatabaseCount('lead_course_interests', 0);
    Queue::assertNothingPushed();
})->with([[['name' => '']], [['whatsapp' => 'invalid']], [['commercial_contact_allowed' => false]]]);

test('disabled integrations do not backfill registrations after activation', function (): void {
    Queue::fake([SendLeadRegistration::class]);
    $course = registrationChaitCourse();
    $course->school->forceFill(['chait_enabled' => false])->save();
    $this->postJson(registrationChaitUrl($course), registrationChaitData())->assertOk();
    $course->school->forceFill(['chait_enabled' => true])->save();

    $this->postJson(registrationChaitUrl($course), registrationChaitData())->assertOk();

    expect(LeadCourseInterest::sole()->delivery)->toBeNull();
    Queue::assertNothingPushed();
});

test('an existing lead without commercial permission is not sent to Chait', function (): void {
    Queue::fake([SendLeadRegistration::class]);
    $course = registrationChaitCourse();
    app(CourseAccess::class)->register($course, array_replace(registrationChaitData(), ['commercial_contact_allowed' => false]), []);

    expect(LeadCourseInterest::sole()->registered_at)->not->toBeNull();
    Queue::assertNothingPushed();
});

test('a rolled back registration does not dispatch or retain an event', function (): void {
    Queue::fake([SendLeadRegistration::class]);
    $course = registrationChaitCourse();
    DB::beginTransaction();
    app(CourseAccess::class)->register($course, registrationChaitData(), []);
    Queue::assertNothingPushed();
    DB::rollBack();

    $this->assertDatabaseCount('lead_course_interests', 0);
    Queue::assertNothingPushed();
});

test('registration succeeds when dispatch fails and reconciliation recovers the pending event', function (): void {
    $course = registrationChaitCourse();
    Queue::shouldReceive('connection')->andThrow(new RuntimeException('Queue unavailable'));

    $this->postJson(registrationChaitUrl($course), registrationChaitData())->assertOk();

    $interest = LeadCourseInterest::sole();
    expect($interest->delivery['chait']['status'])->toBe('pending');
    Queue::fake([SendLeadRegistration::class]);
    $this->artisan('eduflow:reconcile-lead-registration-notices')->assertSuccessful();
    Queue::assertPushed(SendLeadRegistration::class, fn ($job): bool => $job->interestId === $interest->id && $job->eventId === $interest->delivery['chait']['id']);
});

test('a duplicate job delivers only once and records the Chait confirmation', function (): void {
    Queue::fake([SendLeadRegistration::class]);
    $course = registrationChaitCourse();
    app(CourseAccess::class)->register($course, registrationChaitData(), []);
    $interest = LeadCourseInterest::sole();
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendChait')->once()->withArgs(fn (School $school, array $payload): bool => $school->is($course->school) && $payload['event_id'] === $interest->delivery['chait']['id'])->andReturn(['status' => 'accepted', 'reason' => 'flow_started', 'receipt_id' => 'receipt']);
    $job = new SendLeadRegistration($interest->id, $interest->delivery['chait']['id']);

    $job->handle(app(LeadRegistrationChaitDelivery::class), $connections);
    $job->handle(app(LeadRegistrationChaitDelivery::class), $connections);

    expect($interest->refresh()->delivery['chait'])->toMatchArray(['status' => 'accepted', 'attempts' => 1, 'receipt_id' => 'receipt'])->not->toHaveKey('payload');
});

test('pending delivery is skipped after permission or integration is revoked or expired', function (string $condition): void {
    $this->freezeTime();
    Queue::fake([SendLeadRegistration::class]);
    $course = registrationChaitCourse();
    app(CourseAccess::class)->register($course, registrationChaitData(), []);
    $interest = LeadCourseInterest::sole();
    match ($condition) {
        'consent' => $interest->lead->update(['commercial_contact_allowed' => false]),
        'school' => $course->school->forceFill(['chait_enabled' => false])->save(),
        'expired' => $this->travel(25)->hours(),
    };
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldNotReceive('sendChait');

    (new SendLeadRegistration($interest->id, $interest->delivery['chait']['id']))->handle(app(LeadRegistrationChaitDelivery::class), $connections);

    expect($interest->refresh()->delivery['chait'])->toMatchArray(['status' => 'skipped'])->not->toHaveKey('payload');
})->with(['consent', 'school', 'expired']);

test('transient failures retry with a stable event only when receiver idempotency is confirmed', function (bool $confirmed): void {
    $this->freezeTime();
    config(['eduflow.integrations.chait_idempotency_confirmed' => $confirmed]);
    Queue::fake([SendLeadRegistration::class]);
    $course = registrationChaitCourse();
    app(CourseAccess::class)->register($course, registrationChaitData(), []);
    $interest = LeadCourseInterest::sole();
    $eventId = $interest->delivery['chait']['id'];
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendChait')->once()->andThrow(new ChaitDeliveryException('connection_failed', transient: true));
    $job = new SendLeadRegistration($interest->id, $eventId);

    $job->handle(app(LeadRegistrationChaitDelivery::class), $connections);

    expect($interest->refresh()->delivery['chait'])->toMatchArray(['id' => $eventId, 'status' => $confirmed ? 'pending' : 'failed', 'attempts' => 1]);
    if ($confirmed) {
        $this->travel(1)->minutes();
        $success = Mockery::mock(SchoolIntegrationConnections::class);
        $success->shouldReceive('sendChait')->once()->withArgs(fn (School $school, array $payload): bool => $payload['event_id'] === $eventId)->andReturn(['status' => 'accepted']);
        $job->handle(app(LeadRegistrationChaitDelivery::class), $success);
        expect($interest->refresh()->delivery['chait'])->toMatchArray(['status' => 'accepted', 'attempts' => 2]);
    }
})->with([false, true]);

test('an already claimed delivery cannot be sent by a concurrent job', function (): void {
    Queue::fake([SendLeadRegistration::class]);
    $course = registrationChaitCourse();
    app(CourseAccess::class)->register($course, registrationChaitData(), []);
    $interest = LeadCourseInterest::sole();
    $delivery = $interest->delivery;
    $delivery['chait']['status'] = 'sending';
    $delivery['chait']['lease'] = 'another-worker';
    $interest->forceFill(['delivery' => $delivery])->save();
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldNotReceive('sendChait');

    (new SendLeadRegistration($interest->id, $delivery['chait']['id']))->handle(app(LeadRegistrationChaitDelivery::class), $connections);

    expect($interest->refresh()->delivery['chait'])->toMatchArray(['status' => 'sending', 'lease' => 'another-worker', 'attempts' => 0]);
});

test('reconciliation closes expired or uncertain deliveries and safely recovers interrupted jobs', function (string $condition, bool $confirmed, string $status): void {
    $this->freezeTime();
    config(['eduflow.integrations.chait_idempotency_confirmed' => $confirmed]);
    Queue::fake([SendLeadRegistration::class]);
    $course = registrationChaitCourse();
    app(CourseAccess::class)->register($course, registrationChaitData(), []);
    $interest = LeadCourseInterest::sole();
    $delivery = $interest->delivery;
    $delivery['chait']['status'] = 'sending';
    $delivery['chait']['updated_at'] = now()->subMinutes(6)->toIso8601String();
    $delivery['chait']['attempts'] = $condition === 'exhausted' ? 4 : 1;
    $interest->forceFill(['delivery' => $delivery])->save();
    if ($condition === 'expired') {
        $this->travel(25)->hours();
    }
    Queue::fake([SendLeadRegistration::class]);

    $this->artisan('eduflow:reconcile-lead-registration-notices')->assertSuccessful();

    expect($interest->refresh()->delivery['chait']['status'])->toBe($status);
    if ($status === 'pending') {
        Queue::assertPushed(SendLeadRegistration::class, 1);
    } else {
        expect($interest->delivery['chait'])->not->toHaveKey('payload');
        Queue::assertNothingPushed();
    }
})->with([
    ['expired', true, 'failed'],
    ['uncertain', false, 'failed'],
    ['interrupted', true, 'pending'],
    ['exhausted', true, 'failed'],
]);

test('delivery respects retry-after and does not retry permanent failures or a fourth failure', function (string $condition): void {
    $this->freezeTime();
    config(['eduflow.integrations.chait_idempotency_confirmed' => true]);
    Queue::fake([SendLeadRegistration::class]);
    $course = registrationChaitCourse();
    app(CourseAccess::class)->register($course, registrationChaitData(), []);
    $interest = LeadCourseInterest::sole();
    if ($condition === 'exhausted') {
        $delivery = $interest->delivery;
        $delivery['chait']['attempts'] = 3;
        $interest->forceFill(['delivery' => $delivery])->save();
    }
    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendChait')->once()->andThrow(new ChaitDeliveryException('http_error', transient: $condition !== 'permanent', retryAfter: 900));

    (new SendLeadRegistration($interest->id, $interest->delivery['chait']['id']))->handle(app(LeadRegistrationChaitDelivery::class), $connections);

    $attempt = $interest->refresh()->delivery['chait'];
    expect($attempt['status'])->toBe($condition === 'retry_after' ? 'pending' : 'failed');
    if ($condition === 'retry_after') {
        expect($attempt['next_attempt_at'])->toBe(now()->addSeconds(900)->toIso8601String());
    } else {
        expect($attempt)->not->toHaveKey('payload');
    }
})->with(['retry_after', 'permanent', 'exhausted']);
