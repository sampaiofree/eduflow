<?php

namespace App\Jobs;

use App\Services\CatalogMaterials;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PrepareCatalogPages implements ShouldQueue
{
    use Queueable;

    public int $timeout = 75;

    public int $tries = 3;

    public array $backoff = [10, 30];

    /** @param list<int> $pageIds */
    public function __construct(
        public int $offerId,
        public int $contentId,
        public string $revision,
        public array $pageIds,
    ) {}

    public function handle(CatalogMaterials $materials): void
    {
        $materials->prepare($this->offerId, $this->contentId, $this->revision, $this->pageIds);
    }
}
