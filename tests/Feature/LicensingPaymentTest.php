<?php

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
use App\Services\CreditLedger;
use App\Services\EnrollmentWebhookPayload;
use App\Services\EnrollmentWebhookSettings;
use App\Services\LicenseActivation;
use App\Services\LicenseBalance;
use App\Services\LicensingOfferWriter;
use App\Services\PaymentOfferWriter;
use App\Services\SchoolCapabilities;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

test('only authenticated financial events create a pending purchase and duplicate effects are suppressed', function (bool $exclusive): void {
    config(['eduflow.licensing.legacy_test_mode' => ! $exclusive]);
    Queue::fake([SendLicensingClaim::class]);
    config(['eduflow.licensing.paid_provider_verified' => true, 'eduflow.licensing.enabled' => true, 'eduflow.licensing.sales_enabled' => true]);
    $secret = str_repeat('synthetic-', 4);
    $school = School::factory()->create(['licensing_producer_enabled' => true, 'licensing_payment_secret' => $secret, 'licensing_payment_account' => 'synthetic-account', 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    if ($exclusive) {
        app(SchoolCapabilities::class)->registerOfficial($school, true);
    }
    $course = Course::factory()->for($school)->create();
    if ($exclusive) {
        Content::factory()->for($course)->freeVideo()->create();
    }
    $offer = LicensingOffer::factory()->create(['source_course_id' => $course->id, 'producer_school_id' => $school->id, 'enabled' => true]);
    $package = LicensingPackage::factory()->create(['offer_id' => $offer->id, 'published_at' => now(), 'enabled' => true]);
    PaymentOfferMapping::factory()->create(['school_id' => $school->id, 'plan_id' => null, 'purpose' => 'licensing', 'licensing_package_id' => $package->id, 'external_product_id' => 'ADMIN', 'external_offer_id' => 'PAC20']);
    $webhook = EnrollmentWebhook::factory()->create(['school_id' => $school->id, 'enabled' => true, 'identification_strategy' => 'product_offer']);
    $body = ['event' => 'approved', 'event_id' => 'evt-1', 'transaction' => ['code' => 'purchase-1', 'currency' => 'BRL'], 'customer' => ['name' => 'Comprador de teste', 'email' => 'buyer@example.test'], 'items' => [['line_id' => '1', 'product_id' => 'ADMIN', 'offer_id' => 'PAC20', 'amount_cents' => 19700]]];
    $url = route('api.enrollment-webhooks.store', $webhook->key);
    $json = json_encode($body);
    $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_EDUFLOW_SIGNATURE' => 'invalid'], $json)->assertUnauthorized();
    expect(DB::table('licensing_orders')->count())->toBe(0);
    $send = function (array $payload) use ($url, $secret) {
        $json = json_encode($payload);

        return $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_EDUFLOW_SIGNATURE' => hash_hmac('sha256', $json, $secret)], $json);
    };
    $send($body)->assertStatus(202);
    $send($body)->assertStatus(202);
    $body['event_id'] = 'evt-2';
    $send($body)->assertStatus(202);
    expect(DB::table('licensing_orders')->count())->toBe(1)->and(DB::table('licensing_order_items')->count())->toBe(1)->and(SchoolLicense::count())->toBe(0);
    Queue::assertPushed(SendLicensingClaim::class);
})->with(['legacy' => false, 'exclusive pilot' => true]);

test('paid-only webhook activation requires the authenticated adapter and prior reversal prevents later approval', function (bool $exclusive): void {
    config(['eduflow.licensing.legacy_test_mode' => ! $exclusive]);
    Queue::fake([SendLicensingClaim::class, ProcessLicensingOrder::class]);
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.sales_enabled' => true]);
    $secret = str_repeat('test-secret-', 4);
    $school = School::factory()->create(['licensing_producer_enabled' => true, 'licensing_payment_secret' => $secret, 'licensing_payment_account' => 'test-account', 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    if ($exclusive) {
        app(SchoolCapabilities::class)->registerOfficial($school, true);
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
    } else {
        $this->actingAs(User::factory()->hasAttached($school)->create());
    }
    $course = Course::factory()->for($school)->create();
    Content::factory()->for($course)->freeVideo()->create();
    $offer = LicensingOffer::factory()->create(['source_course_id' => $course->id, 'producer_school_id' => $school->id]);
    $package = LicensingPackage::factory()->create(['offer_id' => $offer->id, 'enabled' => true]);
    app(PaymentOfferWriter::class)->save($school, ['purpose' => 'licensing', 'licensing_package_id' => $package->id, 'identification_strategy' => 'product_offer', 'external_product_id' => 'ADMIN', 'external_offer_id' => 'PAC20']);
    $webhook = EnrollmentWebhook::factory()->create(['school_id' => $school->id, 'identification_strategy' => 'product_offer', 'mapping_validated_at' => now(), 'mapping' => array_fill_keys(array_keys(EnrollmentWebhookPayload::fields('product_offer')), ['test'])]);
    $settings = app(EnrollmentWebhookSettings::class);
    expect($settings->canActivate($webhook))->toBeFalse();
    expect(fn () => app(LicensingOfferWriter::class)->publish($offer, true))->toThrow(ValidationException::class);
    config(['eduflow.licensing.paid_provider_verified' => true]);
    expect($settings->canActivate($webhook))->toBeTrue();
    $settings->activate($webhook, true);
    app(LicensingOfferWriter::class)->publish($offer, true);
    expect($package->fresh()->published_at)->not->toBeNull();
    $url = route('api.enrollment-webhooks.store', $webhook->key);
    $body = ['event' => 'refunded', 'event_id' => 'evt-early-reversal', 'transaction' => ['code' => 'buy-early-reversal', 'currency' => 'BRL'], 'items' => [['line_id' => 'one', 'product_id' => 'ADMIN', 'offer_id' => 'PAC20', 'amount_cents' => 19700]]];
    $send = function (array $payload) use ($url, $secret) {
        $json = json_encode($payload);

        return $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_EDUFLOW_SIGNATURE' => hash_hmac('sha256', $json, $secret)], $json);
    };
    $send($body)->assertStatus(202);
    $body['event'] = 'approved';
    $body['event_id'] = 'evt-late-approval';
    $body['customer'] = ['email' => 'late@example.test', 'name' => 'Comprador'];
    $send($body)->assertStatus(202);
    expect(DB::table('licensing_order_items')->sole()->state)->toBe('reversed')->and(DB::table('license_credit_lots')->count())->toBe(0);
    Queue::assertNotPushed(SendLicensingClaim::class);
})->with(['legacy' => false, 'exclusive pilot' => true]);

test('pausing pilot sales rejects new lines on a previously admitted transaction and preserves reversals', function (): void {
    Queue::fake([SendLicensingClaim::class, ProcessLicensingOrder::class]);
    config(['eduflow.licensing.legacy_test_mode' => false, 'eduflow.licensing.enabled' => true, 'eduflow.licensing.sales_enabled' => true, 'eduflow.licensing.paid_provider_verified' => true]);
    $secret = str_repeat('synthetic-', 4);
    $official = School::factory()->create(['licensing_producer_enabled' => true, 'licensing_payment_secret' => $secret, 'licensing_payment_account' => 'synthetic-account', 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    app(SchoolCapabilities::class)->registerOfficial($official, true);
    $course = Course::factory()->for($official)->create();
    Content::factory()->for($course)->freeVideo()->create();
    $offer = LicensingOffer::factory()->for($course, 'sourceCourse')->create(['enabled' => true]);
    $package = LicensingPackage::factory()->create(['offer_id' => $offer->id, 'published_at' => now(), 'enabled' => true]);
    PaymentOfferMapping::factory()->create(['school_id' => $official->id, 'plan_id' => null, 'purpose' => 'licensing', 'licensing_package_id' => $package->id, 'external_offer_id' => 'PAC20']);
    $webhook = EnrollmentWebhook::factory()->create(['school_id' => $official->id, 'enabled' => true, 'identification_strategy' => 'offer_only']);
    $body = ['event' => 'approved', 'event_id' => 'purchase-event', 'transaction' => ['code' => 'purchase', 'currency' => 'BRL'], 'customer' => ['name' => 'Comprador', 'email' => 'buyer@example.test'], 'items' => [['line_id' => 'one', 'offer_id' => 'PAC20', 'amount_cents' => 19700]]];
    $send = function (array $payload) use ($webhook, $secret) {
        $json = json_encode($payload);

        return $this->call('POST', route('api.enrollment-webhooks.store', $webhook->key), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_EDUFLOW_SIGNATURE' => hash_hmac('sha256', $json, $secret)], $json);
    };
    $send($body)->assertStatus(202);
    $order = DB::table('licensing_orders')->sole();
    $activation = app(LicenseActivation::class);
    $activation->activate($activation->issue($order->id), null, ['password' => 'SyntheticPassword123', 'password_confirmation' => 'SyntheticPassword123']);
    $license = SchoolLicense::sole();
    expect(app(LicenseBalance::class)->balance($license))->toBe(20);

    config(['eduflow.licensing.sales_enabled' => false]);
    $body['event_id'] = 'additional-line';
    $body['items'][] = ['line_id' => 'two', 'offer_id' => 'PAC20', 'amount_cents' => 19700];
    $send($body)->assertStatus(202);
    expect(DB::table('licensing_order_items')->where('state', 'approval_pending')->count())->toBe(1);
    expect(DB::table('license_credit_lots')->count())->toBe(1);

    config(['eduflow.licensing.paid_provider_verified' => false]);
    $body['event'] = 'refunded';
    $body['event_id'] = 'refund-event';
    $body['items'] = [$body['items'][0]];
    $send($body)->assertStatus(202);
    app(CreditLedger::class)->reverse(DB::table('licensing_order_items')->where('state', 'reversal_pending')->sole()->id);
    expect(app(LicenseBalance::class)->balance($license))->toBe(0)
        ->and(DB::table('licensing_order_items')->where('state', 'approval_pending')->count())->toBe(1);
});
