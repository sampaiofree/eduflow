<?php

namespace Database\Factories;

use App\Models\School;
use App\Models\SchoolStorageSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SchoolStorageSetting> */
class SchoolStorageSettingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'account_id' => fake()->unique()->md5(),
            'bucket' => 'eduflow-'.fake()->unique()->numerify('########'),
            'access_key_id' => 'test-access-key',
            'secret_access_key' => 'test-secret-key',
            'verified_at' => now(),
        ];
    }
}
