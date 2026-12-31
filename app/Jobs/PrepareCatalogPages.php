<?php

namespace App\Jobs;

use App\Services\CatalogMaterials;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class PrepareCatalogPages implements ShouldQueue
{
    use Queueable;

    public const string QUEUE = 'catalog-materials';

    public int $timeout = 75;

    public int $tries = 3;

    public array $backoff = [10, 30];

    /** @param list<int> $pageIds */
    public function __construct(
        public int $offerId,
        public int $contentId,
        public string $revision,
        public array $pageIds,
    ) {
        if (config('queue.default') === 'database') {
            $this->onQueue(self::QUEUE);
        }
    }

    public function handle(CatalogMaterials $materials): void
    {
        $materials->prepare($this->offerId, $this->contentId, $this->revision, $this->pageIds);
    }

    public function failed(?Throwable $exception): void
    {
        app(CatalogMaterials::class)->failed($this->offerId, $this->contentId, $this->revision);
    }
}
