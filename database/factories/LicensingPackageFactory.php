<?php

namespace Database\Factories;

use App\Models\LicensingOffer;
use App\Models\LicensingPackage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<LicensingPackage> */
class LicensingPackageFactory extends Factory
{
    public function definition(): array
    {
        return ['offer_id' => LicensingOffer::factory(), 'key' => (string) Str::uuid(), 'label' => '20 créditos', 'quantity' => 20, 'price_cents' => 19700, 'checkout_url' => 'https://checkout.example.test/licensing'];
    }

    public function free(): static
    {
        return $this->state(fn (): array => ['is_free' => true, 'price_cents' => 0, 'checkout_url' => null, 'label' => '5 créditos gratuitos', 'quantity' => 5]);
    }
}
