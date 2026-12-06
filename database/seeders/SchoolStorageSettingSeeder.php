<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class SchoolStorageSettingSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('Configure o bucket privado de cada escola na seção Armazenamento do painel.');
    }
}
