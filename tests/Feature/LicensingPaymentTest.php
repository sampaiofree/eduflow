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
use App\Services\EnrollmentWebhookPayload;
use App\Services\EnrollmentWebhookSettings;
use App\Services\LicensingOfferWriter;
use App\Services\PaymentOfferWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

test('only authenticated financial events create a pending purchase and duplicate effects are suppressed', function (): void {
    Queue::fake([SendLicensingClaim::class]);
    config(['eduflow.licensing.paid_provider_verified' => true, 'eduflow.licensing.enabled' => true, 'eduflow.licensing.sales_enabled' => true]);
    $secret = str_repeat('synthetic-', 4);
    $school = School::factory()->create(['licensing_producer_enabled' => true, 'licensing_payment_secret' => $secret, 'licensing_payment_account' => 'synthetic-account']);
    $course = Course::factory()->for($school)->create();
    $offer = LicensingOffer::factory()->create(['source_course_id' => $course->id, 'producer_school_id' => $school->id]);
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
});

test('paid-only webhook activation requires the authenticated adapter and prior reversal prevents later approval', function (): void {
    Queue::fake([SendLicensingClaim::class, ProcessLicensingOrder::class]);
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.sales_enabled' => true]);
    $secret = str_repeat('test-secret-', 4);
    $school = School::factory()->create(['licensing_producer_enabled' => true, 'licensing_payment_secret' => $secret, 'licensing_payment_account' => 'test-account', 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    $this->actingAs(User::factory()->hasAttached($school)->create());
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
});
