<?php

use App\Filament\Pages\PartnerCredits;
use App\Jobs\ProcessLicensingOrder;
use App\Jobs\SendLicensingClaim;
use App\Models\Content;
use App\Models\Course;
use App\Models\EnrollmentWebhook;
use App\Models\LicensingOffer;
use App\Models\LicensingPackage;
use App\Models\PaymentOfferMapping;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\LicenseActivation;
use App\Services\LicensingOfferWriter;
use App\Services\SchoolCapabilities;
use App\Services\SchoolIntegrationConnections;
use App\Services\SchoolWallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config([
        'eduflow.licensing.legacy_test_mode' => false, 'eduflow.licensing.enabled' => true,
        'eduflow.licensing.sales_enabled' => true, 'eduflow.licensing.paid_provider_verified' => true,
        'eduflow.licensing.pilot_emails' => null,
    ]);
    setAdminPanel();
});

/** @return array{EnrollmentWebhook, array, LicensingPackage} */
function kavooCreditPurchase(string $email = 'buyer@example.test'): array
{
    $school = School::factory()->create([
        'licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now(),
        'licensing_payment_secret' => Str::random(48), 'licensing_payment_account' => 'commercial-account',
    ]);
    app(SchoolCapabilities::class)->registerOfficial($school, true);
    $course = Course::factory()->for($school)->create();
    Content::factory()->for($course)->freeVideo()->create();
    $offer = LicensingOffer::factory()->for($course, 'sourceCourse')->create(['catalog_status' => 'available']);
    app(LicensingOfferWriter::class)->items($offer);
    $package = LicensingPackage::factory()->for($offer, 'offer')->create([
        'enabled' => true, 'global_credits' => true, 'quantity' => 20, 'price_cents' => 19700, 'published_at' => now(),
    ]);
    PaymentOfferMapping::factory()->for($school)->create([
        'plan_id' => null, 'purpose' => 'licensing', 'payment_platform' => 'Kavoo',
        'licensing_package_id' => $package->id, 'external_product_id' => '123', 'external_offer_id' => '456',
    ]);
    $hook = EnrollmentWebhook::factory()->for($school)->create(['enabled' => true, 'identification_strategy' => 'product_offer']);
    $body = [
        'status' => ['code' => 'SALE_APPROVED'], 'transaction' => ['code' => 'sale-1'],
        'customer' => ['name' => 'Responsável', 'email' => $email, 'phone' => '+5527999999011'],
        'items' => [['product_id' => 123, 'offer_id' => '456', 'currency' => 'BRL', 'amount_cents' => 19700, 'quantity' => 1]],
    ];

    return [$hook, $body, $package];
}

function postKavooCreditPayment(EnrollmentWebhook $hook, array $body): TestResponse
{
    $json = json_encode($body, JSON_THROW_ON_ERROR);

    return test()->call('POST', route('api.enrollment-webhooks.store', $hook->key), [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_EDUFLOW_SIGNATURE' => hash_hmac('sha256', $json, $hook->school->licensing_payment_secret),
    ], $json);
}

test('a verified Kavoo sale credits only the confirmed partner wallet and reverses once', function (): void {
    Queue::fake([SendLicensingClaim::class]);
    $partner = School::factory()->create(['partner_since' => now()]);
    $legacy = School::factory()->create();
    $buyer = User::factory()->hasAttached([$partner, $legacy])->create();
    [$hook, $body, $package] = kavooCreditPurchase($buyer->email);
    SchoolLicense::factory()->create(['offer_id' => $package->offer_id, 'licensee_school_id' => $partner->id, 'state' => 'suspended']);
    $wallet = app(SchoolWallet::class);

    postKavooCreditPayment($hook, $body)->assertAccepted()->assertJsonPath('status', 'pending_identification');
    postKavooCreditPayment($hook, $body)->assertAccepted()->assertJsonPath('status', 'received');
    $order = DB::table('licensing_orders')->sole();
    Queue::assertPushed(SendLicensingClaim::class, 1);
    $this->assertDatabaseCount('school_credit_lots', 0);

    $token = app(LicenseActivation::class)->issue($order->id);
    $this->get(route('licensing.claim.show', $token))->assertOk()->assertSee('Entrar')->assertDontSee($partner->name);
    $this->actingAs($buyer)->get(route('licensing.claim.show', $token))->assertOk()
        ->assertSee('20 créditos globais')->assertSee($partner->name)->assertDontSee($legacy->name);
    $this->post(route('licensing.claim.activate', $token), ['school_id' => $legacy->id])->assertForbidden();
    $this->post(route('licensing.claim.activate', $token), ['school_id' => $partner->id])->assertRedirect(PartnerCredits::getUrl(panel: 'admin'));
    $this->post(route('licensing.claim.activate', $token))->assertNotFound();
    postKavooCreditPayment($hook, $body + ['event_id' => 'second-notification'])->assertAccepted();

    expect($wallet->balance($partner->id))->toBe(20);
    $this->assertDatabaseCount('school_credit_lots', 1);
    $this->assertDatabaseCount('license_credit_lots', 0);
    $this->assertDatabaseCount('enrollments', 0);
    $this->assertDatabaseHas('school_licenses', ['licensee_school_id' => $partner->id, 'state' => 'suspended']);

    unset($body['status'], $body['customer']);
    $body['event'] = 'refunded';
    postKavooCreditPayment($hook, $body)->assertAccepted();
    postKavooCreditPayment($hook, $body)->assertAccepted();
    expect($wallet->balance($partner->id))->toBe(0);
    $this->assertDatabaseCount('school_credit_entries', 2);
});

test('Kavoo credit payments return 401 without the financial signature or on the wrong connection', function (): void {
    Queue::fake([SendLicensingClaim::class]);
    [$hook, $body] = kavooCreditPurchase();

    $this->postJson(route('api.enrollment-webhooks.store', $hook->key), $body)->assertUnauthorized();
    $hook->forceFill(['identification_strategy' => 'offer_only'])->save();
    postKavooCreditPayment($hook, $body)->assertUnauthorized();

    $this->assertDatabaseCount('licensing_orders', 0);
    Queue::assertNotPushed(SendLicensingClaim::class);
});

test('reconciliation resumes a later global payment item even if the original course license is suspended', function (): void {
    Queue::fake([SendLicensingClaim::class, ProcessLicensingOrder::class]);
    $partner = School::factory()->create(['partner_since' => now()]);
    $buyer = User::factory()->hasAttached($partner)->create();
    [$hook, $body, $package] = kavooCreditPurchase($buyer->email);
    $body['items'][0]['line_id'] = 'main';
    postKavooCreditPayment($hook, $body)->assertAccepted();
    $activation = app(LicenseActivation::class);
    $token = $activation->issue(DB::table('licensing_orders')->sole()->id);
    $activation->activate($token, $buyer, ['school_id' => $partner->id]);
    SchoolLicense::factory()->create(['offer_id' => $package->offer_id, 'licensee_school_id' => $partner->id, 'state' => 'suspended']);
    $body['items'][0]['line_id'] = 'additional';

    postKavooCreditPayment($hook, $body)->assertAccepted();
    Queue::assertPushed(ProcessLicensingOrder::class, 1);
    Queue::fake([SendLicensingClaim::class]);
    $this->artisan('eduflow:reconcile-licensing-operations')->assertSuccessful();
    $this->artisan('eduflow:reconcile-licensing-operations')->assertSuccessful();

    expect(app(SchoolWallet::class)->balance($partner->id))->toBe(40);
    $this->assertDatabaseCount('school_credit_lots', 2);
    Queue::assertNotPushed(SendLicensingClaim::class);
});

test('a signed Kavoo credit event cannot trigger a course-specific package', function (): void {
    Queue::fake([SendLicensingClaim::class]);
    [$hook, $body, $package] = kavooCreditPurchase();
    $package->forceFill(['global_credits' => false])->save();
    $package->offer->forceFill(['enabled' => true])->save();

    postKavooCreditPayment($hook, $body)->assertAccepted()->assertJsonPath('status', 'pending_review');

    $this->assertDatabaseCount('licensing_order_items', 0);
    Queue::assertNotPushed(SendLicensingClaim::class);
});

test('unconfirmed Kavoo events never create access or release credit', function (string $path, mixed $value): void {
    Queue::fake([SendLicensingClaim::class]);
    [$hook, $body] = kavooCreditPurchase();
    data_set($body, $path, $value);
    $body['items'][0]['value'] = 197;

    postKavooCreditPayment($hook, $body)->assertAccepted()->assertJsonPath('status', 'pending_review');

    $this->assertDatabaseCount('licensing_order_items', 0);
    $this->assertDatabaseCount('enrollments', 0);
    Queue::assertNotPushed(SendLicensingClaim::class);
})->with([
    'sandbox' => ['sandbox', true],
    'pending payment' => ['status.code', 'PENDING'],
    'conflicting event' => ['event', 'refunded'],
    'unknown offer' => ['items.0.offer_id', 'other'],
    'ambiguous price unit' => ['items.0.amount_cents', null],
    'underpayment' => ['items.0.amount_cents', 19699],
    'foreign currency' => ['items.0.currency', 'USD'],
    'multiple units' => ['items.0.quantity', 2],
    'missing transaction' => ['transaction.code', ''],
    'missing buyer' => ['customer.email', null],
]);

test('public checkout lets a new buyer create the first school from the emailed claim exactly once', function (): void {
    [$hook, $body, $package] = kavooCreditPurchase();
    $package->forceFill(['bonus_credits' => 3])->save();
    DB::table('platform_settings')->where('id', 1)->update(['partner_options' => '{"mode":"public"}']);
    $this->get(route('global-credits.show'))->assertOk()->assertSeeText('Comprar agora')
        ->assertSee('href="'.$package->checkout_url.'"', false)->assertDontSeeText('Entrar para comprar');
    $this->mock(SchoolIntegrationConnections::class)->shouldReceive('sendEmail')->once()
        ->withArgs(function (School $sender, string $email, string $subject, string $text) use (&$token): bool {
            preg_match('~/ativar/([a-zA-Z0-9]{64})~', $text, $matches);
            $token = $matches[1] ?? null;

            return $token && $email === 'buyer@example.test' && str_contains($text, '23 créditos globais');
        });
    postKavooCreditPayment($hook, $body)->assertAccepted();
    $this->get(route('licensing.claim.show', $token))->assertOk()->assertSeeText('Nome da escola')
        ->assertSeeText('Crie sua senha')->assertSeeText('23 créditos globais')->assertDontSee('name="email"', false);
    $activate = route('licensing.claim.activate', $token);
    $this->post($activate, ['password' => 'curta'])->assertSessionHasErrors(['school_name', 'password']);
    $input = ['school_name' => 'Escola Horizonte', 'password' => 'SenhaSegura123', 'password_confirmation' => 'SenhaSegura123',
        'email' => 'outro@example.test', 'is_superadmin' => true];
    $this->post($activate, $input + ['school_id' => $hook->school_id])->assertForbidden();
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('schools', 1);
    $this->assertDatabaseCount('school_credit_lots', 0);
    $this->post($activate, $input)->assertRedirect(PartnerCredits::getUrl(panel: 'admin'));
    $user = User::sole();
    $school = $user->schools()->sole();
    $this->assertAuthenticatedAs($user);
    expect($user->email)->toBe('buyer@example.test')->and($user->is_superadmin)->toBeFalse()
        ->and($user->email_verified_at)->not->toBeNull()->and($school->partner_since)->not->toBeNull()
        ->and($school->name)->toBe('Escola Horizonte')->and($school->operating_mode)->toBe('licensed')
        ->and(app(SchoolWallet::class)->balance($school->id))->toBe(23);
    $this->post($activate, $input)->assertNotFound();
    $this->assertDatabaseCount('schools', 2);
    $this->assertDatabaseCount('school_credit_lots', 1);
});

test('public registration never exposes an unavailable checkout or sells to the super admin', function (): void {
    [, , $package] = kavooCreditPurchase();
    DB::table('platform_settings')->where('id', 1)->update(['partner_options' => '{"mode":"public"}']);
    $this->actingAs(User::factory()->create(['is_superadmin' => true]))
        ->get(route('global-credits.show'))->assertOk()->assertDontSee($package->checkout_url);
    auth()->logout();
    config(['eduflow.licensing.paid_provider_verified' => false]);
    $this->get(route('global-credits.show'))->assertOk()->assertSeeText('Vendas em breve')
        ->assertDontSee($package->checkout_url)->assertDontSeeText('Comprar agora');
});

test('an account without a school can activate a public purchase after login without replacing its password', function (): void {
    Queue::fake([SendLicensingClaim::class]);
    [$hook, $body] = kavooCreditPurchase();
    DB::table('platform_settings')->where('id', 1)->update(['partner_options' => '{"mode":"public"}']);
    $buyer = User::factory()->create(['email' => 'buyer@example.test']);
    postKavooCreditPayment($hook, $body)->assertAccepted();
    $token = app(LicenseActivation::class)->issue(DB::table('licensing_orders')->sole()->id);
    $this->get(route('licensing.claim.show', $token))->assertSeeText('Entre com sua conta')
        ->assertSessionHas('url.intended', route('licensing.claim.show', $token));
    $this->actingAs($buyer)->get(route('licensing.claim.show', $token))
        ->assertSeeText('Nome da escola')->assertDontSeeText('Crie sua senha');
    $this->post(route('licensing.claim.activate', $token), ['school_name' => 'Nova escola', 'password' => 'OutraSenha123'])
        ->assertRedirect(PartnerCredits::getUrl(panel: 'admin'));
    expect(User::sole()->password)->toBe($buyer->password)
        ->and(app(SchoolWallet::class)->balance($buyer->schools()->sole()->id))->toBe(20);
});

test('guest checkout and school creation respect restrictions that change during payment', function (string $mode, ?string $pilot): void {
    Queue::fake([SendLicensingClaim::class]);
    [$hook, $body, $package] = kavooCreditPurchase();
    DB::table('platform_settings')->where('id', 1)->update(['partner_options' => '{"mode":"public"}']);
    postKavooCreditPayment($hook, $body)->assertAccepted();
    $token = app(LicenseActivation::class)->issue(DB::table('licensing_orders')->sole()->id);
    $this->get(route('licensing.claim.show', $token))->assertOk()->assertSeeText('Nome da escola');

    DB::table('platform_settings')->where('id', 1)->update(['partner_options' => json_encode(['mode' => $mode])]);
    config(['eduflow.licensing.pilot_emails' => $pilot]);
    $this->get(route('global-credits.show'))->assertOk()->assertDontSee($package->checkout_url)->assertSeeText('Entrar para comprar');
    $this->get(route('licensing.claim.show', $token))->assertDontSeeText('Nome da escola');
    $this->post(route('licensing.claim.activate', $token), ['school_name' => 'Escola', 'password' => 'SenhaSegura123', 'password_confirmation' => 'SenhaSegura123'])->assertForbidden();
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('school_credit_lots', 0);
    expect(app(LicenseActivation::class)->pending($token))->not->toBeNull();
})->with([['invite', null], ['admin', null], ['public', 'pilot@example.test']]);

test('an existing buyer must sign in and select the destination without creating another school', function (): void {
    Queue::fake([SendLicensingClaim::class]);
    [$hook, $body] = kavooCreditPurchase();
    DB::table('platform_settings')->where('id', 1)->update(['partner_options' => '{"mode":"public"}']);
    $schools = School::factory()->count(2)->create(['partner_since' => now()]);
    $buyer = User::factory()->hasAttached($schools)->create(['email' => 'buyer@example.test']);
    postKavooCreditPayment($hook, $body)->assertAccepted();
    $token = app(LicenseActivation::class)->issue(DB::table('licensing_orders')->sole()->id);
    $activate = route('licensing.claim.activate', $token);
    $this->get(route('licensing.claim.show', $token))->assertSeeText('Entre com sua conta')->assertDontSee($schools[0]->name);
    $this->post($activate, ['school_name' => 'Outra'])->assertForbidden();
    $this->actingAs(User::factory()->create())->post($activate, ['school_id' => $schools[0]->id])->assertForbidden();
    $this->actingAs($buyer)->get(route('licensing.claim.show', $token))->assertSee($schools[0]->name)
        ->assertSee($schools[1]->name)->assertDontSeeText('Nome da escola');
    $this->post($activate, ['school_name' => 'Outra'])->assertSessionHasErrors('school_id');
    $this->post($activate, ['school_id' => $schools[1]->id])->assertRedirect(PartnerCredits::getUrl(panel: 'admin'));
    expect(app(SchoolWallet::class)->balance($schools[1]->id))->toBe(20)
        ->and(app(SchoolWallet::class)->balance($schools[0]->id))->toBe(0);
    $this->assertDatabaseCount('schools', 3);
});

test('a global package cannot create an account or assign a wallet without a partner school in invitation mode', function (): void {
    Queue::fake([SendLicensingClaim::class]);
    [$hook, $body] = kavooCreditPurchase();
    postKavooCreditPayment($hook, $body)->assertAccepted();
    $token = app(LicenseActivation::class)->issue(DB::table('licensing_orders')->sole()->id);

    $this->get(route('licensing.claim.show', $token))->assertOk()->assertSee('escola parceira ativa')->assertDontSee('Crie sua senha');
    $this->post(route('licensing.claim.activate', $token))->assertForbidden();
    $this->assertDatabaseCount('users', 0);

    $user = User::factory()->hasAttached(School::factory())->create(['email' => 'buyer@example.test']);
    $this->actingAs($user)->post(route('licensing.claim.activate', $token))->assertForbidden();
    $this->assertDatabaseCount('school_credit_lots', 0);
    $this->assertDatabaseCount('license_credit_lots', 0);
});
