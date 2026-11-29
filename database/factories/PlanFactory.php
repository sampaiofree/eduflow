<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Plan> */
class PlanFactory extends Factory
{
    public function definition(): array
    {
        return ['course_id' => Course::factory(), 'school_id' => fn (array $attributes) => Course::findOrFail($attributes['course_id'])->school_id, 'name' => fake()->words(2, true), 'price_cents' => 4990, 'benefits' => ['Acesso ao conteúdo completo'], 'status' => 'inactive', 'sort_order' => 1];
    }

    public function active(): static
    {
        return $this->state(fn (): array => ['status' => 'active', 'checkout_url' => 'https://checkout.example.test/offer?fixed=one#payment', 'delivery_info' => 'Entrega na plataforma externa da escola.']);
    }
}
