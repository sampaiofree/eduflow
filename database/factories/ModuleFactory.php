<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Module;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Module> */
class ModuleFactory extends Factory
{
    public function definition(): array
    {
        return ['course_id' => Course::factory(), 'school_id' => fn (array $attributes) => Course::findOrFail($attributes['course_id'])->school_id, 'title' => fake()->sentence(3), 'type' => 'pdf', 'sort_order' => 1];
    }
}
