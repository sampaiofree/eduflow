<?php

namespace App\Console\Commands;

use App\Models\LicensingOffer;
use App\Services\CatalogEditions;
use App\Services\CatalogMaterials;
use App\Services\LicensingOfferWriter;
use App\Services\SchoolCapabilities;
use Illuminate\Console\Command;
use Throwable;

class PrepareCatalogMaterials extends Command
{
    protected $signature = 'eduflow:prepare-catalog-materials {--course= : ID do curso oficial} {--queue : Agendar apenas preparações pendentes}';

    protected $description = 'Prepara as páginas protegidas das apostilas disponíveis no catálogo de parceiras';

    public function handle(CatalogMaterials $materials, LicensingOfferWriter $writer, SchoolCapabilities $schools): int
    {
        $offers = LicensingOffer::where('producer_school_id', $schools->officialSchoolId())->where('catalog_status', 'available')
            ->whereHas('sourceCourse', fn ($query) => $query->where('status', '!=', 'archived'));
        if ($this->option('course') !== null) {
            $course = filter_var($this->option('course'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (! $course) {
                $this->error('Informe um ID de curso válido.');

                return self::INVALID;
            }
            $offers->where('source_course_id', $course);
        }

        $failed = false;
        foreach ($offers->lazyById() as $offer) {
            if ($this->option('queue')) {
                $status = app(CatalogEditions::class)->statuses([$offer->id])[$offer->id];
                if ($status['state'] !== 'ready') {
                    $materials->schedule($offer, $writer->items($offer), automatic: true);
                }

                continue;
            }
            $items = $writer->items($offer)->keyBy('content_id');
            $ids = $offer->sourceCourse->contents()->where('type', 'pdf')->whereIn('id', $items->keys())->pluck('id');
            foreach ($ids as $id) {
                try {
                    if (! $materials->prepare($offer->id, $id, $items[$id]->revision)) {
                        $failed = true;
                        $this->warn("A apostila {$id} mudou ou saiu do catálogo durante a preparação.");

                        continue;
                    }
                    $this->info("Apostila {$id} preparada.");
                } catch (Throwable $exception) {
                    $materials->failed($offer->id, $id, $items[$id]->revision);
                    report($exception);
                    $failed = true;
                    $this->error("Falha na apostila {$id} do curso {$offer->source_course_id}.");
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
