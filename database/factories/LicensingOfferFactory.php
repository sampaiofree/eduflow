<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\LicensingOffer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<LicensingOffer> */
class LicensingOfferFactory extends Factory
{
    public function definition(): array
    {
        return ['source_course_id' => Course::factory(), 'producer_school_id' => fn (array $attributes) => Course::findOrFail($attributes['source_course_id'])->school_id, 'public_key' => (string) Str::uuid(), 'headline' => fake()->sentence(), 'recovery_policy' => LicensingOffer::DEFAULT_RECOVERY_POLICY];
    }
}
