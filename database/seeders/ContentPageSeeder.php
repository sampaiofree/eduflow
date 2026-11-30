<?php

namespace Database\Seeders;

use App\Models\ContentPage;
use App\Models\Course;
use App\Services\SchoolStorage;
use Illuminate\Database\Seeder;

class ContentPageSeeder extends Seeder
{
    public function run(): void
    {
        $course = Course::where('slug', 'auxiliar-administrativo')->where('status', 'draft')
            ->whereHas('school', fn ($school) => $school->where('slug', 'cr-cursos'))->first();
        if (! $course) {
            $this->command?->warn('O curso piloto em rascunho não está disponível.');

            return;
        }
        $storage = app(SchoolStorage::class);
        if (! $storage->settings($course->school_id)) {
            $this->command?->warn(SchoolStorage::SETUP_REQUIRED);

            return;
        }

        $storage->serialized($course->school_id, function () use ($course): void {
            $content = $course->contents()->firstOrCreate(
                ['title' => 'Demonstração de apostila visual', 'type' => 'pdf'],
                ['school_id' => $course->school_id, 'status' => 'draft', 'access_level' => 'public', 'material_format' => 'images'],
            );
            if ($content->wasRecentlyCreated) {
                ContentPage::factory()->for($content)->count(24)->sequence(fn ($sequence): array => [
                    'sort_order' => $sequence->index + 1,
                    'original_filename' => sprintf('%03d.png', $sequence->index + 1),
                ])->create();
            }
        });
    }
}
