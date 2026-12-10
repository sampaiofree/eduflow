<?php

namespace Database\Factories;

use App\Models\PaymentOfferMapping;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PaymentOfferMapping> */
class PaymentOfferMappingFactory extends Factory
{
    public function definition(): array
    {
        return ['plan_id' => Plan::factory()->active(), 'school_id' => fn (array $attributes): int => Plan::findOrFail($attributes['plan_id'])->school_id, 'external_offer_id' => fake()->unique()->bothify('offer-########')];
    }
}
