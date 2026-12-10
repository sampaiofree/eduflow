<?php

namespace Database\Factories;

use App\Models\EnrollmentWebhook;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EnrollmentWebhook> */
class EnrollmentWebhookFactory extends Factory
{
    public function definition(): array
    {
        $key = bin2hex(random_bytes(32));

        return ['school_id' => School::factory(), 'name' => fake()->company(), 'key' => $key, 'key_hash' => hash('sha256', $key), 'enabled' => false];
    }
}
