<?php

namespace App\Services;

use App\Models\Content;
use App\Models\LicensingOffer;
use App\Models\SchoolStorageSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CatalogEditions
{
    public function __construct(private LicensedMaterialMedia $media, private SchoolStorage $storage, private SchoolCapabilities $schools) {}

    private function storageKey(SchoolStorageSetting $settings): string
    {
        return $settings->id.':'.$settings->version;
    }

    /** @return array<int, array{available: bool, state: string, ready: int, total: int}> */
    public function statuses(array $offerIds, ?array $itemIds = null): array
    {
        $statuses = array_fill_keys($offerIds, ['available' => true, 'state' => 'ready', 'ready' => 0, 'total' => 0]);
        $official = $this->schools->officialSchoolId();
        $items = app(PartnerCatalog::class)->items()->whereIn('i.offer_id', $offerIds)
            ->when($itemIds !== null, fn ($query) => $query->whereIn('i.id', $itemIds))
            ->where('o.producer_school_id', $official)->where('c.type', 'pdf')
            ->leftJoin('catalog_materials as m', 'm.licensing_item_id', 'i.id')
            ->get(['i.offer_id', 'i.revision as current_revision', 'i.free_ceiling as ceiling', 'm.revision', 'm.free_ceiling', 'm.storage_key', 'm.failed_revision', DB::raw('m.snapshot is not null as has_snapshot')]);
        $settings = $items->isNotEmpty() && $official ? $this->storage->settings($official) : null;
        foreach ($items as $item) {
            $status = $statuses[$item->offer_id];
            $status['total']++;
            $usable = $settings && $item->has_snapshot && $item->revision && $item->storage_key === $this->storageKey($settings) && $item->free_ceiling === $item->ceiling;
            if (! $usable) {
                $status['available'] = false;
            }
            if ($usable && $item->revision === $item->current_revision) {
                $status['ready']++;
            } elseif (! $settings || $item->failed_revision === $item->current_revision) {
                $status['state'] = 'failed';
            } elseif ($status['state'] !== 'failed') {
                $status['state'] = 'pending';
            }
            $statuses[$item->offer_id] = $status;
        }

        return $statuses;
    }

    public function assertAvailable(LicensingOffer $offer, array $itemIds): void
    {
        if (! $this->statuses([$offer->id], $itemIds)[$offer->id]['available']) {
            throw $this->unavailable();
        }
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages(['material' => 'As apostilas estão em preparação. Aguarde a liberação do curso no catálogo.']);
    }

    /** @return Collection<int, array{revision: string, title: string, description: ?string, pages: list<array>}> */
    public function forImport(LicensingOffer $offer, array $itemIds): Collection
    {
        $items = app(PartnerCatalog::class)->items()->where('i.offer_id', $offer->id)
            ->whereIn('i.id', $itemIds)->where('c.type', 'pdf')
            ->leftJoin('catalog_materials as m', 'm.licensing_item_id', 'i.id')
            ->get(['i.id', 'i.free_ceiling as ceiling', 'm.revision', 'm.free_ceiling', 'm.storage_key', 'm.snapshot']);
        if ($items->isEmpty()) {
            return collect();
        }
        $settings = $this->storage->settings($offer->producer_school_id);

        return $items->mapWithKeys(function (object $item) use ($settings): array {
            if (! $settings || ! $item->revision || $item->storage_key !== $this->storageKey($settings) || $item->free_ceiling !== $item->ceiling || ! $item->snapshot) {
                throw $this->unavailable();
            }

            return [$item->id => ['revision' => $item->revision] + json_decode($item->snapshot, true, flags: JSON_THROW_ON_ERROR)];
        });
    }

    public function publishIfComplete(LicensingOffer $offer, Content $content, SchoolStorageSetting $settings, object $item): bool
    {
        $pages = [];
        foreach ($content->pages()->get() as $page) {
            $hashes = $this->media->preparedHashes($offer->sourceCourse, $settings, $page, (array) $item);
            if (! $hashes) {
                return false;
            }
            $pages[] = $page->only(['width', 'height', 'sort_order']) + ['hashes' => $hashes];
        }
        if (! $pages) {
            return false;
        }

        return DB::transaction(function () use ($offer, $content, $settings, $item, $pages): bool {
            $current = DB::table('licensing_items')->where('offer_id', $offer->id)->where('id', $item->id)
                ->where('content_id', $content->id)->where('included', true)->whereNull('withdrawn_at')->lockForUpdate()->first();
            if (! $current || $current->revision !== $item->revision || $this->storage->settings($offer->producer_school_id)?->version !== $settings->version) {
                return false;
            }
            DB::table('catalog_materials')->updateOrInsert(['licensing_item_id' => $item->id], [
                'revision' => $item->revision, 'free_ceiling' => $item->free_ceiling, 'storage_key' => $this->storageKey($settings),
                'snapshot' => json_encode($content->only(['title', 'description']) + ['pages' => $pages], JSON_THROW_ON_ERROR),
                'pending_revision' => null, 'failed_revision' => null, 'queued_at' => null,
            ]);

            return true;
        }, 3);
    }
}
