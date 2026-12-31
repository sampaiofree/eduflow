<?php

namespace App\Services;

use App\Models\Course;
use App\Models\School;
use App\Models\SchoolLicense;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LicenseBalance
{
    public function eligible(SchoolLicense $license): Builder
    {
        return $this->availableUnits()->where('license_id', $license->id);
    }

    private function availableUnits(): Builder
    {
        return DB::table('license_credit_units')->where('state', 'available')
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function next(SchoolLicense $license): Builder
    {
        return $this->eligible($license)->orderByRaw('CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END')->orderBy('expires_at')->orderByRaw('CASE WHEN recovery_count > 0 THEN 0 ELSE 1 END')->orderBy(DB::table('license_credit_lots')->select('activated_at')->whereColumn('license_credit_lots.id', 'license_credit_units.lot_id'))->orderBy('lot_id')->orderBy('id');
    }

    public function debt(SchoolLicense $license): int
    {
        return DB::table('license_credit_debts')->where('license_id', $license->id)->where('resolution', 'open')->count();
    }

    public function balance(SchoolLicense $license): int
    {
        $available = $license->state === 'suspended'
            ? DB::table('license_credit_units')->where('license_id', $license->id)->where('state', 'available')->count()
            : $this->eligible($license)->count();

        return $available - $this->debt($license);
    }

    public function available(SchoolLicense $license): int
    {
        return $license->state === 'active' && $this->debt($license) === 0 ? max(0, $this->balance($license)) : 0;
    }

    public function admitsNewEnrollments(Course $course): bool
    {
        if (app(LicensedCourseComposition::class)->required($course) && ! app(LicensedCourseComposition::class)->hasOfficialOrigins($course)) {
            return false;
        }
        $capacity = $this->capacity($course);

        return $capacity === null || (app(LicensingSettings::class)->allowsNewLicensedEnrollments() && $capacity > 0);
    }

    /**
     * @param  Collection<int, Course>  $courses  Public courses with their unblocked licenses.
     * @return Collection<int, Course>
     */
    public function availableCatalogCourses(School $school, Collection $courses): Collection
    {
        $enabled = app(LicensingSettings::class)->allowsNewLicensedEnrollments();
        if ($school->partner_since) {
            $credits = $enabled ? app(SchoolWallet::class)->balance($school->id) : 0;

            return $courses->filter(fn (Course $course): bool => $course->courseLicenses->isNotEmpty()
                && $credits >= $course->courseLicenses->count());
        }

        $ids = $courses->flatMap(fn (Course $course): Collection => $course->courseLicenses->pluck('school_license_id'))->unique();
        if ($ids->isEmpty()) {
            return $courses;
        }

        $available = $enabled ? $this->availableUnits()->whereIn('license_id', $ids)
            ->whereNotIn('license_id', DB::table('license_credit_debts')->select('license_id')->where('resolution', 'open'))
            ->distinct()->pluck('license_id') : collect();

        return $courses->filter(fn (Course $course): bool => $course->courseLicenses->pluck('school_license_id')->diff($available)->isEmpty());
    }

    public function capacity(Course $course): ?int
    {
        $licenses = SchoolLicense::where('licensee_school_id', $course->school_id)->whereIn('id', $course->courseLicenses()->select('school_license_id'))->get();

        if ($course->school->partner_since) {
            $wallet = app(SchoolWallet::class);

            return $licenses->isEmpty() || $wallet->blocked($licenses->load('offer')) ? 0 : intdiv(max(0, $wallet->balance($course->school_id)), $licenses->count());
        }

        return $licenses->isEmpty() ? null : $licenses->map(fn (SchoolLicense $license): int => $this->available($license))->min();
    }
}
