<?php

namespace Database\Seeders;

use App\Models\IssuedCertificate;
use Illuminate\Database\Seeder;

class IssuedCertificateSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('local', 'testing')) {
            IssuedCertificate::factory()->create();
        }
    }
}
