<?php

use App\Jobs\SendEnrollmentNotice;
use App\Models\Enrollment;
use App\Models\School;
use App\Services\EnrollmentChaitDelivery;
use App\Services\SchoolIntegrationConnections;
use App\Services\SchoolIntegrationSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

function chaitDeliveryFixture(): array
{
    $school = School::factory()->create(['chait_enabled' => true, 'chait_webhook_url' => 'https://chait.example.test/webhooks/'.str_repeat('a', 64)]);
    $enrollment = Enrollment::factory()->create(['school_id' => $school->id]);
    $enrollment->lead->forceFill([
        'school_id' => $school->id, 'password' => Hash::make('temporary-credential'),
        'must_change_password' => true, 'temporary_password_expires_at' => now()->addDay(),
    ])->save();
    $enrollment->forceFill(['delivery' => ['chait' => ['id' => 'event-original', 'status' => 'pending']]])->save();
    app(EnrollmentChaitDelivery::class)->prepare($enrollment, $school, 'temporary-credential');
    $connections = Mockery::mock(SchoolIntegrationConnections::class, [app(SchoolIntegrationSettings::class)])
        ->makePartial()->shouldAllowMockingProtectedMethods();
    $connections->shouldReceive('resolveAddresses')->with('chait.example.test')->andReturn(['8.8.8.8']);
    app()->instance(SchoolIntegrationConnections::class, $connections);

    return [$school, $enrollment, $connections];
}

test('Chait confirmation distinguishes flow start from contact updates and ignored events', function (array $body, string $status, string $reason): void {
    [$school, $enrollment, $connections] = chaitDeliveryFixture();
    Http::preventStrayRequests()->fake([$school->chait_webhook_url => Http::response($body)]);

    (new SendEnrollmentNotice($enrollment->id, 'chait', 'event-original', null))->handle($connections);

    expect($enrollment->refresh()->delivery['chait'])->toMatchArray(['status' => $status, 'reason' => $reason])
        ->not->toHaveKey('payload');
    Http::assertSent(fn (Request $request): bool => str_contains($request['mensagem'], 'temporary-credential')
        && str_contains($request['mensagem'], $request['login_url']) && str_contains($request['mensagem'], $request['course']));
    Http::assertSentCount(1);
})->with([
    'flow started' => [['status' => 'processed', 'flow_result' => ['status' => 'started']], 'accepted', 'flow_started'],
    'contact only' => [['status' => 'processed'], 'attention', 'flow_not_confirmed'],
    'ignored' => [['status' => 'ignored'], 'attention', 'ignored'],
    'flow missing' => [['status' => 'processed', 'flow_result' => ['status' => 'flow_unavailable']], 'attention', 'flow_unavailable'],
    'test response' => [['status' => 'received'], 'attention', 'unexpected_confirmation'],
    'completed duplicate' => [['status' => 'duplicate', 'original_status' => 'processed', 'flow_result' => ['status' => 'started']], 'accepted', 'flow_started'],
    'unproven duplicate' => [['status' => 'duplicate'], 'attention', 'unexpected_confirmation'],
]);

test('transient failures retry the exact encrypted event only after idempotency is enabled', function (): void {
    $this->freezeTime();
    config(['eduflow.integrations.chait_idempotency_confirmed' => true]);
    [$school, $enrollment, $connections] = chaitDeliveryFixture();
    Http::preventStrayRequests()->fake([$school->chait_webhook_url => Http::sequence()
        ->push([], 429, ['Retry-After' => '180'])
        ->push(['status' => 'processed', 'flow_result' => ['status' => 'started']])]);
    $job = new SendEnrollmentNotice($enrollment->id, 'chait', 'event-original', null);

    $job->handle($connections);
    $attempt = $enrollment->refresh()->delivery['chait'];
    expect($attempt['status'])->toBe('pending');
    expect($attempt['next_attempt_at'])->toBe(now()->addSeconds(180)->toIso8601String());
    expect($enrollment->getRawOriginal('delivery'))->not->toContain('temporary-credential', 'temporary_password');
    expect($enrollment->toArray())->not->toHaveKey('delivery');
    $job->handle($connections);
    Http::assertSentCount(1);
    $enrollment->course->update(['title' => 'Título alterado após a primeira tentativa']);
    $this->travel(181)->seconds();
    $job->handle($connections);

    $requests = Http::recorded();
    expect($requests[0][0]->data())->toBe($requests[1][0]->data());
    expect($enrollment->refresh()->delivery['chait'])->toMatchArray(['status' => 'accepted', 'attempts' => 2])->not->toHaveKey('payload');
    Http::assertSentCount(2);
});

test('Chait retries remain disabled without receiver idempotency', function (): void {
    [$school, $enrollment, $connections] = chaitDeliveryFixture();
    Http::preventStrayRequests()->fake([$school->chait_webhook_url => Http::failedConnection()]);
    $job = new SendEnrollmentNotice($enrollment->id, 'chait', 'event-original', null);

    $job->handle($connections);
    $job->handle($connections);

    expect($enrollment->refresh()->delivery['chait'])->toMatchArray(['status' => 'failed', 'reason' => 'connection_failed', 'attempts' => 1])->not->toHaveKey('payload');
});

test('permanent errors invalid JSON and asynchronous responses never trigger retries', function (int $httpStatus, mixed $body): void {
    config(['eduflow.integrations.chait_idempotency_confirmed' => true]);
    [$school, $enrollment, $connections] = chaitDeliveryFixture();
    Http::preventStrayRequests()->fake([$school->chait_webhook_url => Http::response($body, $httpStatus)]);
    $job = new SendEnrollmentNotice($enrollment->id, 'chait', 'event-original', null);

    $job->handle($connections);
    $job->handle($connections);

    expect($enrollment->refresh()->delivery['chait'])->toMatchArray(['status' => 'failed', 'reason' => 'invalid_confirmation']);
    Http::assertSentCount(1);
})->with([[401, []], [422, []], [409, []], [200, 'not-json'], [202, ['status' => 'accepted']], [302, []]]);

test('retries stop at four attempts or when Retry-After exceeds credential validity', function (bool $longDelay): void {
    $this->freezeTime();
    config(['eduflow.integrations.chait_idempotency_confirmed' => true]);
    [$school, $enrollment, $connections] = chaitDeliveryFixture();
    Http::preventStrayRequests()->fake([$school->chait_webhook_url => Http::response([], 503, ['Retry-After' => $longDelay ? '90000' : '0'])]);
    $job = new SendEnrollmentNotice($enrollment->id, 'chait', 'event-original', null);

    for ($attempt = 0; $attempt < 4; $attempt++) {
        $job->handle($connections);
        $this->travel(11)->minutes();
    }

    expect($enrollment->refresh()->delivery['chait']['status'])->toBe('failed');
    Http::assertSentCount($longDelay ? 1 : 4);
})->with([true, false]);

test('revoked expired replaced and disabled access never leaves EduFlow', function (string $change): void {
    $this->freezeTime();
    [$school, $enrollment, $connections] = chaitDeliveryFixture();
    match ($change) {
        'revoked' => $enrollment->forceFill(['status' => 'revoked'])->save(),
        'expired' => $this->travel(25)->hours(),
        'password' => $enrollment->lead->forceFill(['password' => Hash::make('another-password')])->save(),
        'disabled' => $school->forceFill(['chait_enabled' => false])->save(),
    };
    Http::preventStrayRequests()->fake();

    (new SendEnrollmentNotice($enrollment->id, 'chait', 'event-original', null))->handle($connections);

    expect($enrollment->refresh()->delivery['chait']['status'])->toBe('skipped');
    Http::assertNothingSent();
})->with(['revoked', 'expired', 'password', 'disabled']);

test('reconciliation recovers a lost dispatch with the original event', function (): void {
    [$school, $enrollment] = chaitDeliveryFixture();
    Queue::fake();

    $this->artisan('eduflow:reconcile-enrollment-notices')->assertSuccessful();

    Queue::assertPushed(SendEnrollmentNotice::class, fn (SendEnrollmentNotice $job): bool => $job->eventId === 'event-original' && $job->enrollmentId === $enrollment->id);
});

test('stale workers require attention unless idempotency is confirmed', function (bool $confirmed, string $expected): void {
    $this->freezeTime();
    config(['eduflow.integrations.chait_idempotency_confirmed' => $confirmed]);
    [$school, $enrollment] = chaitDeliveryFixture();
    $delivery = $enrollment->delivery;
    $delivery['chait'] = array_replace($delivery['chait'], ['status' => 'sending', 'lease' => 'old-worker', 'attempts' => 1, 'updated_at' => now()->subMinutes(6)->toIso8601String()]);
    $enrollment->forceFill(['delivery' => $delivery])->save();
    Queue::fake();

    $this->artisan('eduflow:reconcile-enrollment-notices')->assertSuccessful();

    expect($enrollment->refresh()->delivery['chait']['status'])->toBe($expected);
    Queue::assertPushed(SendEnrollmentNotice::class, $confirmed ? 1 : 0);
})->with([[false, 'failed'], [true, 'pending']]);

test('duplicate workers cannot send while an event is leased', function (): void {
    [$school, $enrollment, $connections] = chaitDeliveryFixture();
    $job = new SendEnrollmentNotice($enrollment->id, 'chait', 'event-original', null);
    Http::preventStrayRequests()->fake([$school->chait_webhook_url => function () use ($job, $connections) {
        $job->handle($connections);

        return Http::response(['status' => 'processed', 'flow_result' => ['status' => 'started']]);
    }]);

    $job->handle($connections);

    expect($enrollment->refresh()->delivery['chait']['attempts'])->toBe(1);
    Http::assertSentCount(1);
});

test('expired pending notifications discard the encrypted credential during reconciliation', function (): void {
    $this->freezeTime();
    [$school, $enrollment] = chaitDeliveryFixture();
    $this->travel(25)->hours();
    Queue::fake();

    $this->artisan('eduflow:reconcile-enrollment-notices')->assertSuccessful();

    expect($enrollment->refresh()->delivery['chait'])->toMatchArray(['status' => 'failed', 'reason' => 'expired'])->not->toHaveKey('payload');
    Queue::assertNothingPushed();
});

test('an old worker cannot overwrite an intentional new event', function (): void {
    [$school, $enrollment, $connections] = chaitDeliveryFixture();
    Http::preventStrayRequests()->fake([$school->chait_webhook_url => function () use ($school, $enrollment) {
        $enrollment->refresh()->forceFill(['delivery' => ['chait' => ['id' => 'manual-new-event', 'status' => 'pending']]])->save();
        app(EnrollmentChaitDelivery::class)->prepare($enrollment, $school, 'temporary-credential');

        return Http::response(['status' => 'processed', 'flow_result' => ['status' => 'started']]);
    }]);

    (new SendEnrollmentNotice($enrollment->id, 'chait', 'event-original', null))->handle($connections);

    expect($enrollment->refresh()->delivery['chait'])->toMatchArray(['id' => 'manual-new-event', 'status' => 'pending', 'attempts' => 0]);
    Http::assertSentCount(1);
});

test('a fresh worker lease is left untouched by reconciliation', function (): void {
    $this->freezeTime();
    [$school, $enrollment] = chaitDeliveryFixture();
    $delivery = $enrollment->delivery;
    $delivery['chait'] = array_replace($delivery['chait'], ['status' => 'sending', 'lease' => 'active-worker', 'updated_at' => now()->toIso8601String()]);
    $enrollment->forceFill(['delivery' => $delivery])->save();
    Queue::fake();

    $this->artisan('eduflow:reconcile-enrollment-notices')->assertSuccessful();

    expect($enrollment->refresh()->delivery['chait']['lease'])->toBe('active-worker');
    Queue::assertNothingPushed();
});

test('a timeout after remote processing retries with the same identity and safe diagnostics', function (): void {
    $this->freezeTime();
    config(['eduflow.integrations.chait_idempotency_confirmed' => true]);
    [$school, $enrollment, $connections] = chaitDeliveryFixture();
    $received = [];
    Http::preventStrayRequests()->fake([$school->chait_webhook_url => function (Request $request) use (&$received) {
        $received[] = $request->data();
        if (count($received) === 1) {
            throw new ConnectionException('Sensitive transport error with temporary-credential');
        }

        return Http::response(['status' => 'duplicate', 'original_status' => 'processed', 'flow_result' => ['status' => 'started']]);
    }]);
    Log::spy();
    $job = new SendEnrollmentNotice($enrollment->id, 'chait', 'event-original', null);

    $job->handle($connections);
    expect($enrollment->refresh()->delivery['chait']['status'])->toBe('pending');
    $this->travel(1)->minutes();
    $job->handle($connections);

    expect($received)->toHaveCount(2);
    expect($received[0])->toBe($received[1]);
    expect($enrollment->refresh()->delivery['chait']['status'])->toBe('accepted');
    Log::shouldHaveReceived('info')->twice()->withArgs(function (string $message, array $context) use ($school): bool {
        $diagnostic = json_encode([$message, $context]);

        return ! str_contains($diagnostic, 'temporary-credential') && ! str_contains($diagnostic, $school->chait_webhook_url)
            && ! str_contains($diagnostic, 'temporary_password') && $context['event_id'] === 'event-original';
    });
});
