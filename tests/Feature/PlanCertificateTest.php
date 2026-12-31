<?php

use App\Models\Enrollment;
use App\Models\Plan;
use App\Services\CertificateIssuer;
use App\Services\CertificateTemplateResolver;
use App\Services\CoursePublishing;
use App\Services\CourseRecordWriter;
use App\Services\SchoolCertificateTemplateSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

test('a purchase freezes the right to a certificate even when the plan later removes it or introduces it', function (): void {
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->active()->create();
    $first = Enrollment::factory()->for($plan)->for($course)->create();
    $writer = app(CourseRecordWriter::class);
    $writer->save($course, Plan::class, ['certificate_hours' => 120], $plan);
    $second = Enrollment::factory()->for($plan)->for($course)->create();
    $writer->save($course, Plan::class, ['certificate_hours' => ''], $plan);

    expect($plan->refresh()->certificate_hours)->toBeNull()
        ->and($first->refresh()->certificate_hours)->toBeNull()
        ->and(app(CertificateIssuer::class)->reference($first->lead, $course))->toBeNull()
        ->and($second->refresh()->certificate_hours)->toBe(120)
        ->and(app(CertificateIssuer::class)->reference($second->lead, $course)->is($second))->toBeTrue();
    expect(fn () => $second->forceFill(['certificate_hours' => 30])->save())->toThrow(ValidationException::class);
});

test('a plan only accepts positive whole certificate hours', function (mixed $hours): void {
    [$course] = managedCourse();
    $plan = Plan::factory()->for($course)->create();
    expect(fn () => app(CourseRecordWriter::class)->save($course, Plan::class, ['certificate_hours' => $hours], $plan))
        ->toThrow(ValidationException::class);
    expect($plan->refresh()->certificate_hours)->toBeNull();
})->with([0, -1, 0.5, 100001, '20h']);

test('publishing checks that the school artwork can be read even for a plan without certification', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    Plan::factory()->for($course)->active()->create();
    $school = configureSchoolCertificate($course->school, true);
    schoolMediaDisk($school)->delete($school->certificate_template_back_path);

    expect(fn () => app(CoursePublishing::class)->publish($course))->toThrow(ValidationException::class, 'modelo de certificado');
    expect($course->refresh()->status)->toBe('draft');
});

test('migration preserves historical downloads and only grants an unambiguous enabled entitlement', function (): void {
    [$course] = managedCourse();
    $plans = Plan::factory()->count(3)->for($course)->active()->create();
    $enrollment = Enrollment::factory()->for($course)->for($plans[0])->create();
    $migration = require database_path('migrations/2026_12_30_071713_move_certificate_hours_to_plans_and_enrollments.php');
    $migration->down();

    $scope = ['school_id' => $course->school_id, 'course_id' => $course->id];
    foreach ([40, 80, 120] as $index => $hours) {
        $certificate = DB::table('certificates')->insertGetId($scope + [
            'title' => 'Formação', 'hours' => $hours, 'issue_enabled' => $index !== 2, 'status' => 'published',
        ]);
        foreach ($index === 0 ? [0, 1] : [$index] as $position) {
            DB::table('certificate_plan')->insert($scope + ['certificate_id' => $certificate, 'plan_id' => $plans[$position]->id]);
        }
        if ($index !== 2) {
            DB::table('issued_certificates')->insert($scope + [
                'lead_id' => $enrollment->lead_id, 'certificate_id' => $certificate, 'status' => 'issued', 'student_name' => 'Maria',
                'hours_snapshot' => $hours, 'front_image_path' => "historico-$hours.enc", 'verification_token' => str_repeat((string) $index, 64),
                'issued_at' => now(),
            ]);
        }
    }
    $migration->up();

    expect($plans->fresh()->pluck('certificate_hours')->all())->toBe([40, null, null])
        ->and($enrollment->refresh()->certificate_hours)->toBe(40);
    $this->assertDatabaseCount('issued_certificates', 2);
    foreach ([40, 80] as $index => $hours) {
        $this->assertDatabaseHas('issued_certificates', [
            'front_image_path' => "historico-$hours.enc", 'hours_snapshot' => $hours, 'verification_token' => str_repeat((string) $index, 64),
        ]);
    }
    expect(app(CertificateIssuer::class)->record($enrollment->lead, $course)->hours_snapshot)->toBe(80);
    expect(fn () => $migration->down())->toThrow(RuntimeException::class);
});

test('a school with legacy published courses can still upload its first artwork before mapping the fields', function (): void {
    fakeSchoolStorage();
    [$course] = managedCourse();
    $course->update(['status' => 'published']);
    $school = $course->school;
    $resolver = app(CertificateTemplateResolver::class);
    $updated = app(SchoolCertificateTemplateSettings::class)->save($school, [
        'template_front_path' => UploadedFile::fake()->image('frente.png', 1000, 700),
        'reviewed_template' => true,
    ], $resolver->school($school)->revision());

    expect($updated->certificate_template_front_path)->not->toBeNull()
        ->and($resolver->configured($updated))->toBeFalse();
});
