<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\CourseLicense;
use App\Models\SchoolLicense;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CourseLicense> */
class CourseLicenseFactory extends Factory
{
    public function definition(): array
    {
        return ['school_license_id' => SchoolLicense::factory(), 'licensee_school_id' => fn (array $attributes) => SchoolLicense::findOrFail($attributes['school_license_id'])->licensee_school_id, 'course_id' => fn (array $attributes) => Course::factory()->create(['school_id' => $attributes['licensee_school_id']])->id, 'attached_at' => now()];
    }
}
