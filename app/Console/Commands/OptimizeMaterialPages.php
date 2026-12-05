<?php

namespace App\Console\Commands;

use App\Models\Content;
use App\Models\ContentPage;
use App\Services\MaterialPages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class OptimizeMaterialPages extends Command
{
    protected $signature = 'eduflow:optimize-material-pages
        {--material= : ID da apostila a otimizar}
        {--all : Processar todas as apostilas visuais publicadas}
        {--dry-run : Apenas listar as páginas elegíveis}';

    protected $description = 'Gera versões leves para a leitura das apostilas visuais publicadas.';

    public function handle(MaterialPages $materialPages): int
    {
        $material = $this->option('material');
        $all = (bool) $this->option('all');
        if ($all === ($material !== null)) {
            $this->error('Informe --material ou --all.');

            return self::INVALID;
        }

        $materials = Content::where('status', 'published')->where('type', 'pdf')->where('material_format', 'images')
            ->whereIn('access_level', ['public', 'registered']);
        if ($material !== null) {
            $materialId = filter_var($material, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($materialId === false || ! $materials->whereKey($materialId)->exists()) {
                $this->error('Informe o ID de uma apostila visual publicada.');

                return self::INVALID;
            }
        }

        $dryRun = (bool) $this->option('dry-run');
        $pages = ContentPage::whereNull('reading_path')->whereIn('content_id', $materials->select('id'));
        if (! $dryRun) {
            $pages->with('content.course');
        }

        $eligible = 0;
        $optimized = 0;
        $failed = 0;
        foreach ($pages->lazyById(50) as $page) {
            $eligible++;
            if ($dryRun) {
                $this->line('Apostila '.$page->content_id.', página '.$page->id.'.');

                continue;
            }

            try {
                $optimized += (int) $materialPages->optimizeReadingPage($page);
            } catch (Throwable $exception) {
                $failed++;
                $this->warn('Falha ao otimizar a página '.$page->id.'.');
                Log::warning('Falha ao otimizar página de apostila', [
                    'school_id' => $page->school_id,
                    'content_id' => $page->content_id,
                    'page_id' => $page->id,
                    'error' => $exception::class,
                ]);
            }
        }

        $this->info($dryRun ? $eligible.' páginas elegíveis.' : $optimized.' páginas otimizadas de '.$eligible.' elegíveis. '.$failed.' falhas.');

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
