<?php

namespace Database\Factories;

use App\Models\School;
use App\Services\SchoolCapabilities;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<School> */
class SchoolFactory extends Factory
{
    public function definition(): array
    {
        return ['name' => fake()->company(), 'slug' => fake()->unique()->slug(3), 'primary_color' => '#06498F', 'cta_color' => '#087E30', 'status' => 'active'];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (School $school): void {
            if (! app(SchoolCapabilities::class)->exclusive()) {
                $school->forceFill(['operating_mode' => null])->save();
            }
        });
    }
}
