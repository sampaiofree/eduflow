<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Course> */
class CourseFactory extends Factory
{
    public function definition(): array
    {
        return ['school_id' => School::factory(), 'title' => fake()->sentence(3), 'slug' => fake()->unique()->slug(3), 'status' => 'draft'];
    }
}
