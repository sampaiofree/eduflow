<?php

namespace Database\Factories;

use App\Models\EnrollmentWebhook;
use App\Models\EnrollmentWebhookPurchase;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EnrollmentWebhookPurchase> */
class EnrollmentWebhookPurchaseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'enrollment_webhook_id' => EnrollmentWebhook::factory(),
            'school_id' => fn (array $attributes): int => EnrollmentWebhook::findOrFail($attributes['enrollment_webhook_id'])->school_id,
            'reference' => hash('sha256', fake()->uuid()),
            'data' => ['name' => 'Maria Silva', 'email' => 'maria@example.test', 'whatsapp' => '5527999999999', 'external_offer_ids' => ['pending']],
            'results' => [['offer_id' => 'pending', 'status' => 'pending', 'reason' => 'Oferta não vinculada.']],
            'status' => 'pending',
        ];
    }
}
