<?php

namespace App\Services;

use App\Models\Content;
use App\Models\LicensingOffer;
use App\Models\School;
use App\Models\SchoolLicense;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PartnerCatalog
{
    public function __construct(private LicensingOfferWriter $writer, private PartnerPlatform $platform) {}

    public function needsFirstCourses(School $school): bool
    {
        if (auth()->user()->is_superadmin) {
            return false;
        }

        if ($school->courses()->where('licensing_import_pending', false)->doesntExist()) {
            return true;
        }

        $imports = session("first_course_imports.{$school->id}", []);

        return $imports && DB::table('licensing_imports')->where('licensee_school_id', $school->id)
            ->whereIn('id', $imports)->whereIn('state', ['pending', 'copying'])->exists();
    }

    public function offers(School $school): Builder
    {
        return $this->catalog()->whereDoesntHave('licenses', fn ($query) => $query->where('licensee_school_id', $school->id)->where(fn ($q) => $q->whereNotNull('restriction')->orWhere('state', '!=', 'active')));
    }

    public function catalog(): Builder
    {
        return LicensingOffer::where('producer_school_id', app(SchoolCapabilities::class)->officialSchoolId())->where('catalog_status', 'available')
            ->whereExists($this->items()->whereColumn('i.offer_id', 'licensing_offers.id')->select('i.id'))
            ->whereHas('producer', fn ($query) => $query->where('status', 'active')->where('licensing_producer_enabled', true))
            ->whereHas('sourceCourse', fn ($query) => $query->whereColumn('school_id', 'licensing_offers.producer_school_id')->where('status', '!=', 'archived'))
            ->when(! app(LicensingSettings::class)->enabled(), fn ($query) => $query->whereRaw('1=0'))->with('sourceCourse');
    }

    public function counts(array $offerIds): Collection
    {
        return $this->items()->whereIn('i.offer_id', $offerIds)
            ->selectRaw('i.offer_id, c.type, COUNT(*) as quantity, COUNT(DISTINCT c.module_id) as modules')->groupBy('i.offer_id', 'c.type')->get()->groupBy('offer_id');
    }

    public function items(): QueryBuilder
    {
        return DB::table('licensing_items as i')
            ->join('licensing_offers as o', 'o.id', '=', 'i.offer_id')
            ->join('contents as c', 'c.id', '=', 'i.content_id')
            ->whereColumn('c.course_id', 'o.source_course_id')->whereColumn('c.school_id', 'o.producer_school_id')
            ->where('i.included', true)->whereNull('i.withdrawn_at')->where('c.status', 'published');
    }

    public function visibleOffer(int $offerId): LicensingOffer
    {
        $school = app(SchoolContext::class)->currentPartner();
        abort_unless($school, 404);

        return $this->offers($school)->findOrFail($offerId);
    }

    public function previewContent(int $offerId, int $contentId): Content
    {
        $offer = $this->visibleOffer($offerId);
        $item = $offer->sourceCourse->contents()
            ->whereIn('id', $this->items()->where('i.offer_id', $offer->id)->select('c.id'))
            ->findOrFail($contentId);

        return $item->setRelation('course', $offer->sourceCourse);
    }

    public function publish(LicensingOffer $offer, string $status, bool $template = false, string $reason = ''): void
    {
        $official = app(LicensingContext::class)->producer();
        abort_unless(auth()->user()->is_superadmin && app(SchoolCapabilities::class)->isOfficial($official), 403);
        validator(compact('status', 'reason'), ['status' => 'required|in:available,partial,commercial', 'reason' => 'required_unless:status,available|string|max:500'])->validate();
        DB::transaction(function () use ($official, $offer, $status, $template, $reason): void {
            School::lockForUpdate()->findOrFail($official->id);
            $offer = LicensingOffer::where('producer_school_id', $official->id)->lockForUpdate()->findOrFail($offer->id);
            $course = $offer->sourceCourse;
            $snapshot = null;
            if ($status === 'available') {
                $items = $this->writer->items($offer);
                if ($course->status === 'archived' || $items->isEmpty() || $course->isLicensed()) {
                    throw ValidationException::withMessages(['catalog' => 'Publique ao menos uma aula ou apostila autorizada e utilizável.']);
                }
                foreach ($course->contents()->with('pages')->whereIn('id', $items->pluck('content_id'))->get() as $content) {
                    if (! app(LicensedCourseComposition::class)->usable($content, true)) {
                        throw ValidationException::withMessages(['catalog' => 'Confira a mídia de '.$content->title.'.']);
                    }
                }
                if ($template) {
                    $snapshot = app(CommercialTemplate::class)->snapshot($course, $items);
                }
            }
            $offer->forceFill(['catalog_status' => $status, 'commercial_template' => $snapshot, 'revision' => $offer->revision + 1])->save();
            if ($status === 'available') {
                app(CatalogMaterials::class)->schedule($offer, $items);
            }
            $this->platform->audit($official->id, 'catalog_'.$status, ['offer' => $offer->id, 'reason' => $reason, 'template' => $template]);
        }, 3);
    }

    public function restrict(int $school, int $offer, ?string $restriction, string $reason): void
    {
        $producer = app(LicensingContext::class)->producer();
        abort_unless(auth()->user()->is_superadmin && app(SchoolCapabilities::class)->isOfficial($producer), 403);
        validator(compact('restriction', 'reason'), ['restriction' => 'nullable|in:partial,commercial', 'reason' => 'required|string|max:500'])->validate();
        DB::transaction(function () use ($producer, $school, $offer, $restriction, $reason): void {
            $target = School::whereNotNull('partner_since')->lockForUpdate()->findOrFail($school);
            $source = LicensingOffer::where('producer_school_id', $producer->id)->lockForUpdate()->findOrFail($offer);
            $this->license($target, $source)->forceFill(['restriction' => $restriction])->save();
            $this->platform->audit($school, 'catalog_restriction', compact('offer', 'restriction', 'reason'));
        });
    }

    private function license(School $school, LicensingOffer $offer): SchoolLicense
    {
        $license = SchoolLicense::where('licensee_school_id', $school->id)->where('offer_id', $offer->id)->lockForUpdate()->first();
        if (! $license) {
            $license = new SchoolLicense;
            $license->forceFill(['licensee_school_id' => $school->id, 'offer_id' => $offer->id, 'producer_school_id' => $offer->producer_school_id])->save();
        }

        return $license;
    }

    public function add(int $schoolId, int $offerId, int $revision, bool $template): int
    {
        return DB::transaction(function () use ($schoolId, $offerId, $revision, $template): int {
            $school = app(LicensingContext::class)->school();
            abort_unless($school->partner_since && $school->id === $schoolId, 403);
            $official = app(SchoolCapabilities::class)->officialSchoolId();
            School::whereIn('id', [$schoolId, $official])->orderBy('id')->lockForUpdate()->get();
            $offer = LicensingOffer::where('producer_school_id', $official)->lockForUpdate()->findOrFail($offerId);
            if ($offer->catalog_status !== 'available' || $offer->revision !== $revision || ($template && ! $offer->commercial_template)) {
                throw ValidationException::withMessages(['offer' => 'A oferta mudou. Revise este curso antes de continuar.']);
            }
            $license = $this->license($school, $offer);
            $command = 'catalog-'.$offerId;
            $previous = DB::table('licensing_imports')->where('licensee_school_id', $schoolId)->where('command_id', $command)->first();
            if ($previous && $previous->state !== 'failed') {
                return $previous->id;
            }

            return app(LicenseImport::class)->prepare($license, $command, template: $template, revision: $revision);
        }, 3);
    }
}
