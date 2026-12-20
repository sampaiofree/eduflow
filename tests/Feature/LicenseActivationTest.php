<?php

use App\Jobs\SendLicensingClaim;
use App\Models\Content;
use App\Models\Course;
use App\Models\LicensingOffer;
use App\Models\LicensingPackage;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\LicenseActivation;
use App\Services\LicenseBalance;
use App\Services\SchoolCapabilities;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

test('a free claim creates the school and credits only after verification', function (bool $exclusive): void {
    config(['eduflow.licensing.legacy_test_mode' => ! $exclusive]);
    Queue::fake([SendLicensingClaim::class]);
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.sales_enabled' => true]);
    $producer = School::factory()->create(['licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    $course = Course::factory()->for($producer)->create();
    if ($exclusive) {
        app(SchoolCapabilities::class)->registerOfficial($producer, true);
        Content::factory()->for($course)->freeVideo()->create();
    }
    $offer = LicensingOffer::factory()->create(['source_course_id' => $course->id, 'producer_school_id' => $producer->id, 'enabled' => true]);
    $package = LicensingPackage::factory()->free()->create(['offer_id' => $offer->id, 'enabled' => true, 'published_at' => now()]);
    $service = app(LicenseActivation::class);
    $service->requestFree($offer, $package->id, ['name' => 'Escola teste', 'email' => 'buyer@example.test', 'phone' => '27999990000', 'document' => '529.982.247-25']);
    Queue::assertPushed(SendLicensingClaim::class);
    expect(SchoolLicense::count())->toBe(0)->and(User::count())->toBe(0);
    $order = DB::table('licensing_orders')->sole();
    expect($order->buyer_contact)->not->toContain('529.982.247-25', 'buyer@example.test');
    $token = $service->issue($order->id);
    expect($service->pending($token)->id)->toBe($order->id)->and(SchoolLicense::count())->toBe(0);
    [$user, $school] = $service->activate($token, null, ['password' => 'SyntheticPassword123', 'password_confirmation' => 'SyntheticPassword123']);
    $license = SchoolLicense::sole();
    expect($user->is_superadmin)->toBeFalse()->and($user->schools()->pluck('schools.id')->all())->toBe([$school->id])->and(app(LicenseBalance::class)->balance($license))->toBe(5)->and($service->pending($token))->toBeNull();
    $service->requestFree($offer, $package->id, ['name' => 'Outra escola', 'email' => 'other@example.test', 'phone' => '27999990001', 'document' => '52998224725']);
    expect(DB::table('licensing_orders')->count())->toBe(1)->and(SchoolLicense::count())->toBe(1);
})->with(['legacy' => false, 'exclusive pilot' => true]);

test('an existing account must authenticate and choose an explicitly linked school', function (bool $exclusive): void {
    config(['eduflow.licensing.legacy_test_mode' => ! $exclusive]);
    Queue::fake([SendLicensingClaim::class]);
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.sales_enabled' => true]);
    $producer = School::factory()->create(['licensing_producer_enabled' => true, 'smtp_enabled' => true, 'smtp_verified_at' => now()]);
    $course = Course::factory()->for($producer)->create();
    if ($exclusive) {
        app(SchoolCapabilities::class)->registerOfficial($producer, true);
        Content::factory()->for($course)->freeVideo()->create();
    }
    $offer = LicensingOffer::factory()->create(['source_course_id' => $course->id, 'producer_school_id' => $producer->id, 'enabled' => true]);
    $package = LicensingPackage::factory()->free()->create(['offer_id' => $offer->id, 'enabled' => true, 'published_at' => now()]);
    [$first, $second, $unrelated] = School::factory()->count(3)->create();
    $user = User::factory()->hasAttached([$first, $second])->create(['email' => 'existing@example.test']);
    $password = $user->password;
    $activation = app(LicenseActivation::class);
    $activation->requestFree($offer, $package->id, ['name' => 'Escola existente', 'email' => $user->email, 'phone' => '27999990000', 'document' => '52998224725']);
    $token = $activation->issue(DB::table('licensing_orders')->sole()->id);
    expect(fn () => $activation->activate($token, null, []))->toThrow(HttpException::class);
    expect(fn () => $activation->activate($token, $user, ['school_id' => $unrelated->id]))->toThrow(ValidationException::class);
    [$same, $selected] = $activation->activate($token, $user, ['school_id' => $second->id]);
    expect($same->id)->toBe($user->id)->and($selected->id)->toBe($second->id)->and($same->fresh()->password)->toBe($password)->and(SchoolLicense::sole()->licensee_school_id)->toBe($second->id)->and($activation->pending($token))->toBeNull();
})->with(['legacy' => false, 'exclusive pilot' => true]);
