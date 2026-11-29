<?php

namespace Database\Factories;

use App\Models\Certificate;
use App\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Certificate> */
class CertificateFactory extends Factory
{
    public function definition(): array
    {
        return ['course_id' => Course::factory(), 'school_id' => fn (array $attributes) => Course::findOrFail($attributes['course_id'])->school_id, 'title' => fake()->sentence(3), 'hours' => 40, 'status' => 'draft', 'sort_order' => 1];
    }
}
