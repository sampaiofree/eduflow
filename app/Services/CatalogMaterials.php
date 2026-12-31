<?php

namespace App\Services;

use App\Jobs\PrepareCatalogPages;
use App\Models\Content;
use App\Models\ContentPage;
use App\Models\LicensingOffer;
use Illuminate\Support\Collection;

class CatalogMaterials
{
    private const int PAGES_PER_JOB = 5;

    public function __construct(
        private LicensingOfferWriter $writer,
        private LicensedMaterialMedia $media,
        private SchoolStorage $storage,
        private SchoolCapabilities $schools,
    ) {}

    public function refreshItem(Content $source): void
    {
        if (! auth()->user()?->is_superadmin || $source->school_id !== $this->schools->officialSchoolId()) {
            return;
        }

        $offer = LicensingOffer::where('source_course_id', $source->course_id)->where('producer_school_id', $source->school_id)
            ->where('catalog_status', 'available')->first();
        if ($offer) {
            $this->schedule($offer, $this->writer->items($offer)->where('content_id', $source->id));
        }
    }

    /** @param Collection<int, object> $items */
    public function schedule(LicensingOffer $offer, Collection $items): void
    {
        $pages = ContentPage::where('school_id', $offer->producer_school_id)->whereIn('content_id', $items->pluck('content_id'))
            ->orderBy('id')->get(['id', 'content_id'])->groupBy('content_id');

        $byContent = $items->keyBy('content_id');
        foreach ($pages as $contentId => $group) {
            foreach (array_chunk($group->modelKeys(), self::PAGES_PER_JOB) as $ids) {
                PrepareCatalogPages::dispatch($offer->id, $contentId, $byContent[$contentId]->revision, $ids)->afterCommit();
            }
        }
    }

    /** @param list<int>|null $pageIds */
    public function prepare(int $offerId, int $contentId, string $revision, ?array $pageIds = null): bool
    {
        $offer = LicensingOffer::where('producer_school_id', $this->schools->officialSchoolId())
            ->where('catalog_status', 'available')->find($offerId);
        if (! $offer || $offer->sourceCourse->status === 'archived') {
            return false;
        }
        $item = app(PartnerCatalog::class)->items()->where('i.offer_id', $offerId)->where('i.content_id', $contentId)
            ->where('i.revision', $revision)->where('c.type', 'pdf')->first('i.*');
        if (! $item) {
            return false;
        }
        $content = $offer->sourceCourse->contents()->with('module')->findOrFail($contentId);
        if ($this->writer->revision($content, $item->free_ceiling) !== $revision) {
            return false;
        }

        $settings = $this->storage->requireSettings($offer->producer_school_id);
        $pages = $content->pages()->when($pageIds !== null, fn ($query) => $query->whereKey($pageIds))->get();
        foreach ($pages as $page) {
            $this->media->preparePage($offer->sourceCourse, $settings, $page, (array) $item);
        }

        return $pages->isNotEmpty();
    }
}
