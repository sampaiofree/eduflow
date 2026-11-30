<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Services\CoverVariants;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class OptimizeCourseCovers extends Command
{
    protected $signature = 'eduflow:optimize-covers {--certificates : Incluir imagens de certificados} {--course= : ID do curso a otimizar}';

    protected $description = 'Gera versões WebP para capas de cursos existentes.';

    public function handle(CoverVariants $variants): int
    {
        $courses = Course::query();
        if (! $this->option('certificates')) {
            $courses->whereNotNull('cover_path');
        }
        if ($this->option('course') !== null) {
            $courseId = filter_var($this->option('course'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($courseId === false) {
                $this->error('Informe um ID de curso válido.');

                return self::INVALID;
            }
            $courses->whereKey($courseId);
        }

        $optimized = 0;
        $failed = false;
        foreach ($courses->lazyById() as $course) {
            try {
                $optimized += $variants->optimizeExisting($course, (bool) $this->option('certificates'));
            } catch (Throwable) {
                $failed = true;
                $this->warn('Imagem indisponível para otimização no curso '.$course->id.'.');
                Log::warning('Falha ao otimizar capa do curso', ['course_id' => $course->id]);
            }
        }

        $this->info($optimized.' imagens otimizadas.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
