<?php

use App\Jobs\SendEnrollmentNotice;
use App\Models\Course;
use App\Models\CourseLicense;
use App\Models\Enrollment;
use App\Models\Plan;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\EnrollmentWriter;
use App\Services\LeadDeletion;
use App\Services\LicenseBalance;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

test('licensed enrollments debit exactly once and the global switch blocks new but not previous operations', function (): void {
    Queue::fake([SendEnrollmentNotice::class]);
    config(['eduflow.licensing.enabled' => true, 'eduflow.licensing.enrollments_enabled' => true]);
    $school = School::factory()->create(['smtp_enabled' => true, 'smtp_verified_at' => now()]);
    $admin = User::factory()->hasAttached($school)->create();
    $this->actingAs($admin);
    $course = Course::factory()->for($school)->create(['status' => 'published']);
    $plan = Plan::factory()->for($course)->active()->create();
    $license = SchoolLicense::factory()->create(['licensee_school_id' => $school->id]);
    CourseLicense::factory()->create(['school_license_id' => $license->id, 'course_id' => $course->id, 'licensee_school_id' => $school->id]);
    grantTestCredits($license, 1);
    $data = ['name' => 'Aluno teste', 'email' => 'student@example.test', 'whatsapp' => '27999990000', 'course_id' => $course->id, 'plan_id' => $plan->id, 'command_id' => 'example-command'];
    $writer = app(EnrollmentWriter::class);
    $enrollment = $writer->create($admin, $data);
    expect(app(LicenseBalance::class)->balance($license))->toBe(0)->and($course->fresh()->first_enrolled_at)->not->toBeNull();
    config(['eduflow.licensing.enabled' => false]);
    expect($writer->create($admin, $data)->id)->toBe($enrollment->id);
    expect(fn () => $writer->create($admin, array_replace($data, ['command_id' => 'new', 'email' => 'new@example.test', 'whatsapp' => '27999990001'])))->toThrow(ValidationException::class);
    $writer->changeStatus($admin, $enrollment, false);
    $writer->changeStatus($admin, $enrollment, true);
    expect(app(LicenseBalance::class)->balance($license))->toBe(0);
    expect(fn () => $writer->delete($admin, $enrollment))->toThrow(ValidationException::class);
    expect(fn () => app(LeadDeletion::class)->delete($enrollment->lead))->toThrow(ValidationException::class);
    $writer->cancel($admin, $enrollment, 'Cancelamento solicitado');
    $writer->cancel($admin, $enrollment, 'Cancelamento solicitado');
    expect($enrollment->fresh()->status)->toBe('cancelled')->and(app(LicenseBalance::class)->balance($license))->toBe(1)->and(Enrollment::count())->toBe(1);
    Queue::assertPushed(SendEnrollmentNotice::class, 2);
});
