<?php

use App\Filament\Resources\Schools\Pages\EditEnrollmentWebhook;
use App\Jobs\SendEnrollmentNotice;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentWebhook;
use App\Models\EnrollmentWebhookPurchase;
use App\Models\Lead;
use App\Models\PaymentOfferMapping;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Services\EnrollmentWebhookPayload;
use App\Services\SchoolIntegrationConnections;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

function cartWebhookFixture(bool $transaction = true): array
{
    $school = School::factory()->create(['smtp_enabled' => true, 'chait_enabled' => true]);
    $webhook = EnrollmentWebhook::factory()->create(['school_id' => $school->id, 'enabled' => true, 'mapping_validated_at' => now(), 'mapping' => [
        'name' => ['customer', 'name'], 'email' => ['customer', 'email'], 'whatsapp' => ['customer', 'phone'],
        'external_offer_id' => ['items', ['wildcard' => true], 'offer_id'],
        ...($transaction ? ['external_reference' => ['transaction', 'code']] : []),
    ]]);
    foreach (['987', '988'] as $code) {
        $course = Course::factory()->create(['school_id' => $school->id, 'status' => 'published', 'title' => 'Curso '.$code]);
        $plan = Plan::factory()->active()->create(['course_id' => $course->id, 'name' => 'Plano '.$code]);
        PaymentOfferMapping::factory()->create(['school_id' => $school->id, 'external_offer_id' => $code, 'plan_id' => $plan->id]);
    }

    return [$school, $webhook, route('api.enrollment-webhooks.store', ['key' => $webhook->key])];
}

function cartWebhookPayload(array $codes = [987, 988], string $transaction = '#KVTESTE0001'): array
{
    return ['customer' => ['name' => 'Maria Silva', 'email' => 'maria@example.test', 'phone' => '+5527999999999'],
        'transaction' => ['code' => $transaction], 'items' => array_map(fn (mixed $code): array => ['offer_id' => $code], $codes)];
}

test('a cart creates one account and all distinct enrollments with one consolidated notice per channel', function (): void {
    Queue::fake();
    [$school, $webhook, $url] = cartWebhookFixture();
    $response = $this->postJson($url, cartWebhookPayload([987, 988, 987]))->assertCreated()
        ->assertJsonPath('processing_status', 'complete')->assertJsonCount(2, 'results');
    $password = Lead::sole()->password;
    $this->postJson($url, cartWebhookPayload([988, 987]))->assertOk()->assertJsonPath('created', false);
    $this->assertDatabaseCount('leads', 1);
    $this->assertDatabaseCount('enrollments', 2);
    $this->assertDatabaseCount('enrollment_webhook_purchases', 1);
    expect(Lead::sole()->password)->toBe($password);
    expect(Enrollment::pluck('external_reference')->unique())->toHaveCount(2);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);

    $connections = Mockery::mock(SchoolIntegrationConnections::class);
    $connections->shouldReceive('sendEmail')->once()->withArgs(function (School $sender, string $recipient, string $subject, string $text, string $html): bool {
        expect($recipient)->toBe('maria@example.test');
        expect($text)->toContain('Curso 987 — Plano 987', 'Curso 988 — Plano 988', 'Senha temporária:');
        expect($html)->toContain('Curso 987', 'Curso 988');

        return true;
    });
    $connections->shouldReceive('sendChait')->once()->withArgs(function (School $sender, array $payload): bool {
        expect(array_column($payload['courses'], 'course'))->toBe(['Curso 987', 'Curso 988']);
        expect($payload)->toHaveKey('temporary_password');

        return true;
    })->andReturn(['status' => 'accepted']);
    foreach (Queue::pushed(SendEnrollmentNotice::class) as $job) {
        $job->handle($connections);
        $job->handle($connections);
    }
    $this->postJson($url, cartWebhookPayload())->assertOk()->assertJsonPath('created', false);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('pending offers are durable and recovered through the panel without resending delivered access', function (): void {
    Queue::fake();
    [$school, $webhook, $url] = cartWebhookFixture();
    $id = $this->postJson($url, cartWebhookPayload([987, 989, 988]))->assertStatus(207)
        ->assertJsonPath('processing_status', 'partial')->assertJsonPath('results.1.reason', 'Oferta não vinculada.')->json('purchase_id');
    $purchase = EnrollmentWebhookPurchase::findOrFail($id);
    expect($purchase->getRawOriginal('data'))->not->toContain('Maria Silva', 'maria@example.test', '#KVTESTE0001');
    expect($purchase->toArray())->not->toHaveKey('data');
    $originalPassword = Lead::sole()->password;
    $notice = Enrollment::findOrFail($purchase->notice_enrollment_id);
    $delivery = $notice->delivery;
    foreach ($delivery as &$attempt) {
        $attempt['status'] = 'accepted';
    }
    unset($attempt);
    $notice->forceFill(['delivery' => $delivery])->save();
    $plan = Plan::where('school_id', $school->id)->firstOrFail();
    PaymentOfferMapping::factory()->create(['school_id' => $school->id, 'external_offer_id' => '989', 'plan_id' => $plan->id]);
    setAdminPanel();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id])
        ->assertSee('Oferta 989')->call('retryPurchase', $id)->assertHasNoErrors()->assertNotified('Compra recuperada');
    expect($purchase->fresh()->status)->toBe('complete');
    expect(Lead::sole()->password)->toBe($originalPassword);
    $this->assertDatabaseCount('enrollments', 3);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('entirely unknown carts remain recoverable without creating an account', function (): void {
    Queue::fake();
    [$school, $webhook, $url] = cartWebhookFixture();
    $this->postJson($url, cartWebhookPayload([989]))->assertUnprocessable()->assertJsonPath('processing_status', 'pending');
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('enrollments', 0);
    expect(EnrollmentWebhookPurchase::sole()->status)->toBe('pending');
    Queue::assertNothingPushed();
});

test('legacy transaction references prevent duplicates while additional offers are released', function (): void {
    Queue::fake();
    [$school, $webhook, $url] = cartWebhookFixture();
    $source = 'payment_webhook_'.$webhook->id;
    $reference = 'tx_v1_'.hash('sha256', '#KVTESTE0001');
    $plan = PaymentOfferMapping::where('school_id', $school->id)->where('external_offer_id', '987')->firstOrFail()->plan;
    $legacy = Enrollment::factory()->create(['school_id' => $school->id, 'plan_id' => $plan->id, 'course_id' => $plan->course_id,
        'enrollment_webhook_id' => $webhook->id, 'external_offer_id' => '987', 'source' => $source, 'external_reference' => $reference,
        'external_payload_hash' => hash_hmac('sha256', json_encode([$source, $reference, 'Maria Silva', 'maria@example.test', '5527999999999', $plan->course_id, $plan->id, '987']), config('app.key')),
        'status' => 'revoked', 'revoked_at' => now()]);
    $legacy->lead->forceFill(['email' => 'maria@example.test', 'whatsapp_normalized' => '5527999999999', 'password' => 'existing-password'])->save();
    $originalPassword = $legacy->lead->fresh()->password;

    $this->postJson($url, cartWebhookPayload())->assertCreated()->assertJsonPath('results.0.created', false)->assertJsonPath('results.0.status', 'revoked');
    $this->postJson($url, cartWebhookPayload())->assertOk()->assertJsonPath('created', false);
    $this->assertDatabaseCount('enrollments', 2);
    $this->assertDatabaseCount('leads', 1);
    expect($legacy->fresh()->status)->toBe('revoked');
    expect($legacy->lead->fresh()->password)->toBe($originalPassword);
    Queue::assertNothingPushed();
});

test('different purchases and webhooks have independent references', function (): void {
    Queue::fake();
    [$school, $webhook, $url] = cartWebhookFixture();
    $other = EnrollmentWebhook::factory()->create(['school_id' => $school->id, 'enabled' => true, 'mapping' => $webhook->mapping]);
    $this->postJson($url, cartWebhookPayload())->assertCreated();
    $this->postJson($url, cartWebhookPayload(transaction: '#KVTESTE0002'))->assertCreated();
    $this->postJson(route('api.enrollment-webhooks.store', ['key' => $other->key]), cartWebhookPayload())->assertCreated();
    $this->assertDatabaseCount('enrollments', 6);
    $this->assertDatabaseCount('leads', 1);
    expect(Enrollment::pluck('external_reference')->unique())->toHaveCount(6);
});

test('fallback references deduplicate each offer across differently sized carts', function (): void {
    Queue::fake();
    [, , $url] = cartWebhookFixture(false);
    $this->postJson($url, cartWebhookPayload([987]))->assertCreated();
    $this->postJson($url, cartWebhookPayload([987, 988, 987]))->assertCreated()->assertJsonPath('results.0.created', false);
    $this->postJson($url, cartWebhookPayload([988]))->assertOk()->assertJsonPath('created', false);
    $this->assertDatabaseCount('enrollments', 2);
    $this->assertDatabaseCount('leads', 1);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});

test('array mappings preserve literal dots and asterisks and support nested arrays', function (): void {
    Queue::fake();
    [, $webhook, $url] = cartWebhookFixture();
    $mapping = $webhook->mapping;
    $mapping['external_offer_id'] = ['data.items', ['wildcard' => true], '*', ['wildcard' => true], 'offer.id'];
    $webhook->forceFill(['mapping' => $mapping])->save();
    $payload = cartWebhookPayload() + ['data.items' => [['*' => [['offer.id' => 987], ['offer.id' => 988]]]]];
    $parser = app(EnrollmentWebhookPayload::class);
    $fields = $parser->analyze(json_encode($payload));
    $entry = collect($fields)->firstWhere('segments', $mapping['external_offer_id']);
    expect($entry['offers'])->toHaveCount(2);
    $this->postJson($url, $payload)->assertCreated()->assertJsonCount(2, 'results');
    $mapping['external_offer_id'] = ['*'];
    $webhook->forceFill(['mapping' => $mapping])->save();
    $this->postJson($url, cartWebhookPayload(transaction: 'literal') + ['*' => 987])->assertCreated()->assertJsonCount(1, 'results');
});

test('invalid or empty array members cannot silently disappear', function (array $items): void {
    Queue::fake();
    [, , $url] = cartWebhookFixture();
    $payload = cartWebhookPayload();
    $payload['items'] = $items;
    $this->postJson($url, $payload)->assertUnprocessable();
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('enrollments', 0);
    Queue::assertNothingPushed();
})->with([
    'empty' => [[]],
    'missing' => [[['offer_id' => 987], []]],
    'null' => [[['offer_id' => 987], ['offer_id' => null]]],
    'float' => [[['offer_id' => 987.5]]],
]);

test('cart previews show every destination and test reception creates no purchases or accounts', function (): void {
    Queue::fake();
    [$school, $webhook, $url] = cartWebhookFixture();
    setAdminPanel();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id])
        ->call('analyzePayload', json_encode(cartWebhookPayload([987, 988, 989])))->assertHasNoErrors()
        ->assertSee('Ofertas identificadas: 3')->assertSee('Curso 987')->assertSee('Curso 988')->assertSee('Não vinculada')->assertSee('Identificador da transação');
    $webhook->forceFill(['enabled' => false, 'testing_until' => now()->addMinutes(15)])->save();
    $this->postJson($url, cartWebhookPayload())->assertOk()->assertJsonPath('test', true);
    $this->assertDatabaseCount('leads', 0);
    $this->assertDatabaseCount('enrollments', 0);
    $this->assertDatabaseCount('enrollment_webhook_purchases', 0);
    Queue::assertNothingPushed();
});

test('administrators cannot retry purchases belonging to another webhook or school', function (): void {
    Queue::fake();
    [$school, $webhook] = cartWebhookFixture();
    $foreign = EnrollmentWebhookPurchase::factory()->create();
    $other = EnrollmentWebhook::factory()->create(['school_id' => $school->id]);
    $sameSchool = EnrollmentWebhookPurchase::factory()->create(['enrollment_webhook_id' => $other->id, 'school_id' => $school->id]);
    setAdminPanel();
    $this->actingAs(User::factory()->hasAttached($school)->create());
    foreach ([$foreign, $sameSchool] as $purchase) {
        Livewire::test(EditEnrollmentWebhook::class, ['record' => $school->id, 'webhook' => $webhook->id])
            ->call('retryPurchase', $purchase->id)->assertNotFound();
    }
    $this->assertDatabaseCount('enrollments', 0);
    Queue::assertNothingPushed();
});

function cartConcurrentDelivery(string $databasePath, string $key, string $json): Closure
{
    return static function () use ($databasePath, $key, $json): int {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $databasePath,
            'database.connections.sqlite.busy_timeout' => 10000, 'cache.default' => 'array', 'queue.default' => 'database']);
        DB::purge('sqlite');
        $request = Request::create('/api/v1/webhooks/enrollment/'.$key, 'POST', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: $json);

        return app(Kernel::class)->handle($request)->getStatusCode();
    };
}

test('simultaneous carts commit every offer once and enqueue a single notice per channel', function (): void {
    $this->refreshDatabase();
    $databasePath = tempnam(sys_get_temp_dir(), 'eduflow-cart-');
    $originalConnection = DB::getDefaultConnection();
    config(['database.connections.cart_race' => array_replace(config('database.connections.sqlite'), ['database' => $databasePath, 'busy_timeout' => 10000])]);
    DB::setDefaultConnection('cart_race');
    try {
        Artisan::call('migrate', ['--database' => 'cart_race', '--force' => true, '--no-interaction' => true]);
        [, $webhook] = cartWebhookFixture();
        $key = $webhook->key;
        $json = json_encode(cartWebhookPayload([987, 988, 987]), JSON_THROW_ON_ERROR);
        $deliver = cartConcurrentDelivery($databasePath, $key, $json);
        $statuses = Concurrency::driver('process')->run([$deliver, $deliver], timeout: 20);
        sort($statuses);
        expect($statuses)->toBe([200, 201]);
        expect(Enrollment::count())->toBe(2);
        expect(Lead::count())->toBe(1);
        expect(EnrollmentWebhookPurchase::count())->toBe(1);
        expect(DB::table('jobs')->count())->toBe(2);
    } finally {
        DB::disconnect('cart_race');
        DB::setDefaultConnection($originalConnection);
        foreach ([$databasePath, $databasePath.'-wal', $databasePath.'-shm'] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
});
