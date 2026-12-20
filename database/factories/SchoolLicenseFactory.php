<?php

namespace Database\Factories;

use App\Models\LicensingOffer;
use App\Models\School;
use App\Models\SchoolLicense;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SchoolLicense> */
class SchoolLicenseFactory extends Factory
{
    public function definition(): array
    {
        return ['offer_id' => LicensingOffer::factory(), 'producer_school_id' => fn (array $attributes) => LicensingOffer::findOrFail($attributes['offer_id'])->producer_school_id, 'licensee_school_id' => School::factory()];
    }
}
