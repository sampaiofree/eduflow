<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lead;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Enrollment> */
class EnrollmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'school_id' => fn (array $attributes): int => Course::findOrFail($attributes['course_id'])->school_id,
            'lead_id' => fn (array $attributes): int => Lead::query()->create([
                'school_id' => $attributes['school_id'], 'name' => fake()->name(),
                'whatsapp_normalized' => '55279'.fake()->unique()->numerify('########'), 'commercial_contact_allowed' => false,
            ])->id,
            'plan_id' => fn (array $attributes): int => Plan::factory()->create(['course_id' => $attributes['course_id']])->id,
            'status' => 'active',
            'source' => 'manual',
        ];
    }
}
