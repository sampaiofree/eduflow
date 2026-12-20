<?php

use App\Models\Course;
use App\Models\CourseLicense;
use App\Models\Enrollment;
use App\Models\LicensingOffer;
use App\Models\LicensingPackage;
use App\Models\PaymentOfferMapping;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\LicensingContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

test('existing destinations default to enrollment and external checkout', function (): void {
    $enrollment = Enrollment::factory()->create();
    $mapping = PaymentOfferMapping::factory()->create(['plan_id' => $enrollment->plan_id]);
    expect($mapping->fresh()->purpose)->toBe('enrollment')
        ->and($enrollment->plan->checkout_mode)->toBe('external')
        ->and($enrollment->course->isLicensed())->toBeFalse();
    $mapping->licensing_package_id = LicensingPackage::factory()->create()->id;
    expect(fn () => $mapping->save())->toThrow(ValidationException::class);
});

test('a licensing relationship is permanent and cross school links are refused', function (): void {
    $license = SchoolLicense::factory()->create();
    $course = Course::factory()->create(['school_id' => $license->licensee_school_id]);
    $link = CourseLicense::factory()->create(['school_license_id' => $license->id, 'licensee_school_id' => $course->school_id, 'course_id' => $course->id]);
    expect($course->isLicensed())->toBeTrue();
    expect(fn () => $link->delete())->toThrow(ValidationException::class);
    $other = Course::factory()->create();
    expect(fn () => CourseLicense::factory()->create(['school_license_id' => $license->id, 'licensee_school_id' => $license->licensee_school_id, 'course_id' => $other->id]))->toThrow(QueryException::class);
});

test('producer and licensee views require the selected school even for an administrator of both', function (): void {
    config(['eduflow.licensing.enabled' => true]);
    $producer = School::factory()->create(['licensing_producer_enabled' => true]);
    $licensee = School::factory()->create();
    $course = Course::factory()->for($producer)->create();
    $offer = LicensingOffer::factory()->create(['source_course_id' => $course->id, 'producer_school_id' => $producer->id]);
    $license = SchoolLicense::factory()->create(['offer_id' => $offer->id, 'producer_school_id' => $producer->id, 'licensee_school_id' => $licensee->id]);
    $user = User::factory()->hasAttached([$producer, $licensee])->create();
    $this->actingAs($user)->withSession(['school_context_id' => $producer->id]);
    expect(Gate::allows('supervise', $license))->toBeTrue()->and(Gate::allows('view', $license))->toBeFalse();
    expect(app(LicensingContext::class)->sold()->pluck('id')->all())->toBe([$license->id]);
    $this->withSession(['school_context_id' => $licensee->id]);
    expect(Gate::allows('supervise', $license))->toBeFalse()->and(Gate::allows('view', $license))->toBeTrue();
    expect(app(LicensingContext::class)->purchased()->pluck('id')->all())->toBe([$license->id]);
});

test('the first enrollment backfill is repeatable and the mapping constraint rejects an invalid destination', function (): void {
    $enrollment = Enrollment::factory()->create(['created_at' => now()->subDays(5)]);
    $course = $enrollment->course;
    DB::table('courses')->where('id', $course->id)->update(['first_enrolled_at' => null]);
    $this->artisan('eduflow:backfill-first-enrollment')->assertSuccessful();
    $first = $course->fresh()->first_enrolled_at;
    $this->artisan('eduflow:backfill-first-enrollment')->assertSuccessful();
    expect($first->equalTo($enrollment->created_at))->toBeTrue()->and($course->fresh()->first_enrolled_at->equalTo($first))->toBeTrue();
    expect(fn () => DB::table('payment_offer_mappings')->insert(['school_id' => $course->school_id, 'purpose' => 'licensing', 'external_offer_id' => 'invalid', 'plan_id' => $enrollment->plan_id]))->toThrow(QueryException::class);
});
