<?php

use App\Jobs\SendEnrollmentNotice;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentWebhook;
use App\Models\Lead;
use App\Models\PaymentOfferMapping;
use App\Models\Plan;
use App\Models\School;
use App\Services\EnrollmentWebhookSettings;
use App\Services\EnrollmentWriter;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

function webhookPayload(string|int|float $code = 'Offer001'): array
{
    return ['buyer' => ['name' => 'Maria Silva', 'email' => 'maria@example.test', 'phone' => '5527999999999'], 'offer' => ['code' => $code]];
}

function enrollmentWebhookFixture(): array
{
    $school = School::factory()->create();
    $course = Course::factory()->create(['school_id' => $school->id, 'status' => 'published']);
    $plan = Plan::factory()->active()->create(['course_id' => $course->id]);
    $offer = PaymentOfferMapping::factory()->create(['school_id' => $school->id, 'plan_id' => $plan->id, 'external_offer_id' => 'Offer001']);
    $webhook = EnrollmentWebhook::factory()->create(['school_id' => $school->id, 'enabled' => true, 'mapping_validated_at' => now(), 'mapping' => [
        'name' => ['buyer', 'name'], 'email' => ['buyer', 'email'], 'whatsapp' => ['buyer', 'phone'], 'external_offer_id' => ['offer', 'code'],
    ]]);

    return [$school, $course, $plan, $offer, $webhook, route('api.enrollment-webhooks.store', ['key' => $webhook->key])];
}

function concurrentWebhookDelivery(string $databasePath, string $key, string $json): Closure
{
    return static function () use ($databasePath, $key, $json): int {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $databasePath,
            'database.connections.sqlite.busy_timeout' => 10000, 'cache.default' => 'array', 'queue.default' => 'database']);
        DB::purge('sqlite');
        $request = Request::create('/api/v1/webhooks/enrollment/'.$key, 'POST', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: $json);

        return app(Kernel::class)->handle($request)->getStatusCode();
    };
}

test('a webhook resolves the offer and creates one enrollment and two channel notices', function (): void {
    Queue::fake();
    [$school, $course, $plan, $offer, $webhook, $url] = enrollmentWebhookFixture();
    $id = $this->postJson($url, webhookPayload())->assertCreated()->assertJsonPath('created', true)->json('enrollment_id');
    $enrollment = Enrollment::findOrFail($id);
    $password = $enrollment->lead->password;
    expect($enrollment->plan_id)->toBe($plan->id)->and($enrollment->course_id)->toBe($course->id)
        ->and($enrollment->external_offer_id)->toBe('Offer001')->and($enrollment->enrollment_webhook_id)->toBe($webhook->id);
    $this->postJson($url, webhookPayload())->assertOk()->assertJsonPath('enrollment_id', $id)->assertJsonPath('created', false);
    expect($enrollment->lead->fresh()->password)->toBe($password);
    $this->assertDatabaseCount('leads', 1);
    $this->assertDatabaseCount('enrollments', 1);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('multiple offer codes grant the same plan and existing students retain their password', function (): void {
    Queue::fake();
    [$school, $course, $plan, $offer, $webhook, $url] = enrollmentWebhookFixture();
    $this->postJson($url, webhookPayload())->assertCreated();
    $lead = Lead::sole();
    $password = $lead->password;
    PaymentOfferMapping::factory()->create(['school_id' => $school->id, 'plan_id' => $plan->id, 'external_offer_id' => 'Promo001']);
    $this->postJson($url, webhookPayload('Promo001'))->assertCreated();
    expect($lead->fresh()->password)->toBe($password);
    $this->assertDatabaseCount('leads', 1);
    $this->assertDatabaseCount('enrollments', 2);
    Queue::assertPushed(SendEnrollmentNotice::class, 4);
});

test('unknown offers and incompatible buyer values create no contacts', function (array $payload): void {
    Queue::fake();
    [, , , , , $url] = enrollmentWebhookFixture();
    $this->postJson($url, $payload)->assertUnprocessable();
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('enrollments', 0);
    Queue::assertNothingPushed();
})->with([
    'unknown' => [webhookPayload('unknown')],
    'case sensitive' => [webhookPayload('offer001')],
    'float' => [webhookPayload(123.5)],
    'missing phone' => [array_replace_recursive(webhookPayload(), ['buyer' => ['phone' => null]])],
    'invalid email' => [array_replace_recursive(webhookPayload(), ['buyer' => ['email' => 'invalid']])],
    'invalid phone' => [array_replace_recursive(webhookPayload(), ['buyer' => ['phone' => '123']])],
]);

test('offer codes preserve case, leading zeros and large integer precision', function (): void {
    Queue::fake();
    [$school, $course, $plan, , , $url] = enrollmentWebhookFixture();
    foreach (['0001', 'CASE', 'case', '9223372036854775808'] as $code) {
        PaymentOfferMapping::factory()->create(['school_id' => $school->id, 'plan_id' => $plan->id, 'external_offer_id' => $code]);
        $json = json_encode(webhookPayload($code), JSON_THROW_ON_ERROR);
        if ($code === '9223372036854775808') {
            $json = str_replace('"9223372036854775808"', '9223372036854775808', $json);
        }
        $id = $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json'], $json)->assertCreated()->json('enrollment_id');
        expect(Enrollment::findOrFail($id)->external_offer_id)->toBe($code);
    }
});

test('revoked enrollments remain revoked on replay even after the offer is removed and plan deactivated', function (): void {
    Queue::fake();
    [, , $plan, $offer, , $url] = enrollmentWebhookFixture();
    $id = $this->postJson($url, webhookPayload())->assertCreated()->json('enrollment_id');
    Enrollment::findOrFail($id)->forceFill(['status' => 'revoked', 'revoked_at' => now()])->save();
    $offer->delete();
    $plan->update(['status' => 'inactive']);
    $this->postJson($url, webhookPayload())->assertOk()->assertJsonPath('status', 'revoked')->assertJsonPath('created', false);
    $this->assertDatabaseCount('enrollments', 1);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('identity conflicts and changed replay data cannot create another enrollment', function (): void {
    Queue::fake();
    [, , , , , $url] = enrollmentWebhookFixture();
    $this->postJson($url, webhookPayload())->assertCreated();
    $this->postJson($url, array_replace_recursive(webhookPayload(), ['buyer' => ['email' => 'other@example.test']]))->assertConflict();
    $this->postJson($url, array_replace_recursive(webhookPayload(), ['buyer' => ['phone' => '5527999999998']]))->assertUnprocessable();
    $this->assertDatabaseCount('leads', 1);
    $this->assertDatabaseCount('enrollments', 1);
});

test('optional transaction references are case sensitive and never fall back when missing', function (): void {
    Queue::fake();
    [, , , , $webhook, $url] = enrollmentWebhookFixture();
    $webhook->forceFill(['mapping' => $webhook->mapping + ['external_reference' => ['sale']]])->save();
    $this->postJson($url, webhookPayload())->assertUnprocessable();
    $this->postJson($url, webhookPayload() + ['sale' => 'Tx001'])->assertCreated();
    $this->postJson($url, webhookPayload() + ['sale' => 'Tx001'])->assertOk()->assertJsonPath('created', false);
    $this->postJson($url, webhookPayload() + ['sale' => 'tx001'])->assertCreated();
    $this->assertDatabaseCount('enrollments', 2);
});

test('test mode captures only minimized samples and expires without enabling enrollment', function (): void {
    Queue::fake();
    [, , , , $webhook, $url] = enrollmentWebhookFixture();
    $webhook->forceFill(['enabled' => false, 'testing_until' => now()->addMinutes(15)])->save();
    $payload = webhookPayload() + ['card' => ['number' => '4111111111111111'], 'token' => 'very-secret-token'];
    $this->postJson($url, $payload)->assertOk()->assertJsonPath('test', true);
    $fields = Cache::get(app(EnrollmentWebhookSettings::class)->sampleKey($webhook, 'received'));
    $cached = json_encode($fields);
    expect($cached)->not->toContain('Maria Silva', '5527999999999', '4111111111111111', 'very-secret-token', 'maria@example.test');
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('enrollments', 0);
    Queue::assertNothingPushed();
    $this->travel(16)->minutes();
    $this->postJson($url, webhookPayload())->assertUnprocessable();
    expect($webhook->fresh()->enabled)->toBeFalse();
});

test('webhooks reject invalid credentials, disabled integrations and inactive schools', function (): void {
    Queue::fake();
    [$school, , , , $webhook, $url] = enrollmentWebhookFixture();
    $this->postJson(route('api.enrollment-webhooks.store', ['key' => str_repeat('0', 64)]), webhookPayload())->assertUnauthorized();
    $this->postJson(route('api.enrollment-webhooks.store', ['key' => 'bad']), webhookPayload())->assertUnauthorized();
    $webhook->forceFill(['enabled' => false])->save();
    $this->postJson($url, webhookPayload())->assertUnprocessable();
    $school->update(['status' => 'inactive']);
    $this->postJson($url, webhookPayload())->assertUnauthorized();
    $this->assertDatabaseCount('enrollments', 0);
});

test('the same offer code in another school cannot cross enrollment boundaries', function (): void {
    Queue::fake();
    [$school, , $plan, , , $url] = enrollmentWebhookFixture();
    [$other, , $otherPlan, , , $otherUrl] = enrollmentWebhookFixture();
    $first = $this->postJson($url, webhookPayload() + ['school_id' => $other->id, 'plan_id' => $otherPlan->id])->assertCreated()->json('enrollment_id');
    $second = $this->postJson($otherUrl, webhookPayload())->assertCreated()->json('enrollment_id');
    expect(Enrollment::findOrFail($first)->plan_id)->toBe($plan->id)
        ->and(Enrollment::findOrFail($first)->school_id)->toBe($school->id)
        ->and(Enrollment::findOrFail($second)->plan_id)->toBe($otherPlan->id);
});

test('literal dotted keys differ from nested keys and arrays are not interpreted as carts', function (): void {
    Queue::fake();
    [, , , , $webhook, $url] = enrollmentWebhookFixture();
    $webhook->forceFill(['mapping' => array_replace($webhook->mapping, ['external_offer_id' => ['offer.code']])])->save();
    $this->postJson($url, webhookPayload() + ['offer.code' => 'Offer001'])->assertCreated();
    $this->postJson($url, webhookPayload())->assertUnprocessable();
    $this->postJson($url, [webhookPayload()])->assertUnprocessable();
});

test('oversized, malformed, too deep and excessive field payloads are rejected', function (string $json): void {
    Queue::fake();
    [, , , , , $url] = enrollmentWebhookFixture();
    $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json'], $json)->assertUnprocessable();
    $this->assertDatabaseCount('leads', 0);
    Queue::assertNothingPushed();
})->with([
    'malformed' => ['{'],
    'oversized' => [json_encode(['value' => str_repeat('x', 131072)])],
    'deep' => [str_repeat('{"a":', 22).'"x"'.str_repeat('}', 22)],
    'fields' => [json_encode(array_combine(range(1, 501), array_fill(0, 501, 'value')))],
]);

test('rate limiting is shared by a school and temporary failures do not log secrets', function (): void {
    [$school, , , , $webhook, $url] = enrollmentWebhookFixture();
    RateLimiter::increment('enrollment-webhook:school:'.$school->id, 60, 60);
    $this->postJson($url, webhookPayload())->assertTooManyRequests()->assertHeader('Retry-After');
    RateLimiter::clear('enrollment-webhook:school:'.$school->id);
    Log::spy();
    $writer = Mockery::mock(EnrollmentWriter::class);
    $writer->shouldReceive('createFromWebhook')->once()->andThrow(new RuntimeException('sensitive-raw-payload'));
    app()->instance(EnrollmentWriter::class, $writer);
    $this->postJson($url, webhookPayload())->assertStatus(503)->assertDontSee('sensitive-raw-payload')->assertDontSee($webhook->key);
    Log::shouldHaveReceived('warning')->once()->with('Falha temporária no webhook de matrícula', ['webhook_id' => $webhook->id]);
});

test('simultaneous deliveries commit one enrollment and enqueue notices only once', function (): void {
    $this->refreshDatabase();
    $databasePath = tempnam(sys_get_temp_dir(), 'eduflow-webhook-');
    $originalConnection = DB::getDefaultConnection();
    config(['database.connections.webhook_race' => array_replace(config('database.connections.sqlite'), ['database' => $databasePath, 'busy_timeout' => 10000])]);
    DB::setDefaultConnection('webhook_race');
    try {
        Artisan::call('migrate', ['--database' => 'webhook_race', '--force' => true, '--no-interaction' => true]);
        [$school, , , , $webhook] = enrollmentWebhookFixture();
        $key = $webhook->key;
        $json = json_encode(webhookPayload(), JSON_THROW_ON_ERROR);
        $deliver = concurrentWebhookDelivery($databasePath, $key, $json);
        $statuses = Concurrency::driver('process')->run([$deliver, $deliver], timeout: 20);
        sort($statuses);
        expect($statuses)->toBe([200, 201]);
        expect(Enrollment::count())->toBe(1);
        expect(Lead::count())->toBe(1);
        expect(DB::table('jobs')->count())->toBe(2);
    } finally {
        DB::disconnect('webhook_race');
        DB::setDefaultConnection($originalConnection);
        foreach ([$databasePath, $databasePath.'-wal', $databasePath.'-shm'] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
});
