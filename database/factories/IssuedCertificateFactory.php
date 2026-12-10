<?php

namespace Database\Factories;

use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\IssuedCertificate;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<IssuedCertificate> */
class IssuedCertificateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'enrollment_id' => Enrollment::factory(),
            'school_id' => fn (array $attributes): int => Enrollment::findOrFail($attributes['enrollment_id'])->school_id,
            'course_id' => fn (array $attributes): int => Enrollment::findOrFail($attributes['enrollment_id'])->course_id,
            'lead_id' => fn (array $attributes): int => Enrollment::findOrFail($attributes['enrollment_id'])->lead_id,
            'plan_id' => fn (array $attributes): int => Enrollment::findOrFail($attributes['enrollment_id'])->plan_id,
            'certificate_id' => fn (array $attributes): int => Certificate::factory()->create(['course_id' => $attributes['course_id']])->id,
            'student_name' => fn (array $attributes): string => Enrollment::findOrFail($attributes['enrollment_id'])->lead->name,
        ];
    }
}
