<?php

namespace Database\Seeders;

use App\Models\CertificateFormation;
use Illuminate\Database\Seeder;

class CertificateFormationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (app()->environment('local', 'testing')) {
            CertificateFormation::factory()->create();
        }
    }
}
