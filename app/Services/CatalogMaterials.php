<?php

namespace App\Services;

use App\Jobs\PrepareCatalogPages;
use App\Models\Content;
use App\Models\LicensingOffer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CatalogMaterials
{
    private const int PAGES_PER_JOB = 5;

    public function __construct(
        private LicensingOfferWriter $writer,
        private LicensedMaterialMedia $media,
        private SchoolStorage $storage,
        private SchoolCapabilities $schools,
        private CatalogEditions $editions,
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
    public function schedule(LicensingOffer $offer, Collection $items, bool $automatic = false): void
    {
        $books = $offer->sourceCourse->contents()->where('type', 'pdf')->whereIn('id', $items->pluck('content_id'))
            ->with('module')->get()->keyBy('id');
        if ($books->isEmpty()) {
            return;
        }
        $settings = $this->storage->settings($offer->producer_school_id);
        $editions = DB::table('catalog_materials')->whereIn('licensing_item_id', $items->pluck('id'))
            ->get(['licensing_item_id', 'pending_revision', 'queued_at', 'failed_revision'])->keyBy('licensing_item_id');
        foreach ($items as $item) {
            $content = $books->get($item->content_id);
            $edition = $editions->get($item->id);
            if (! $content || ($automatic && ($edition?->failed_revision === $item->revision
                || ($edition?->pending_revision === $item->revision && $edition->queued_at > now()->subHour()->toDateTimeString())))) {
                continue;
            }
            if ($settings && $this->editions->publishIfComplete($offer, $content, $settings, $item)) {
                continue;
            }
            $ids = $content->pages()->pluck('id')->all();
            DB::table('catalog_materials')->updateOrInsert(['licensing_item_id' => $item->id], [
                'pending_revision' => $item->revision, 'queued_at' => now(), 'failed_revision' => null,
            ]);
            if (! $settings || ! $ids) {
                $this->failed($offer->id, $content->id, $item->revision);

                continue;
            }
            foreach (array_chunk($ids, self::PAGES_PER_JOB) as $batch) {
                PrepareCatalogPages::dispatch($offer->id, $content->id, $item->revision, $batch)->afterCommit();
            }
        }
    }

    public function failed(int $offerId, int $contentId, string $revision): void
    {
        $item = DB::table('licensing_items')->where('offer_id', $offerId)->where('content_id', $contentId)->where('revision', $revision)->value('id');
        if ($item) {
            DB::table('catalog_materials')->where('licensing_item_id', $item)->where('pending_revision', $revision)
                ->update(['failed_revision' => $revision, 'pending_revision' => null, 'queued_at' => null]);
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

        $complete = $this->editions->publishIfComplete($offer, $content, $settings, $item);

        return $pageIds === null ? $complete : $pages->isNotEmpty();
    }
}
