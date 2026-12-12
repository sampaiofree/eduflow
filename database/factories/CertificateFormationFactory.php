<?php

namespace Database\Factories;

use App\Models\CertificateFormation;
use App\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CertificateFormation>
 */
class CertificateFormationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'school_id' => fn (array $attributes) => Course::findOrFail($attributes['course_id'])->school_id,
            'name' => fake()->unique()->sentence(3),
        ];
    }
}
