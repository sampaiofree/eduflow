<?php

namespace App\Services;

use App\Models\Course;
use App\Models\School;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class PartnerDashboardCourses
{
    /** @return array{courses: LengthAwarePaginator, nextCourse: ?Course, failedImport: bool, listed: int, needsCredits: bool, hasPix: bool, needsPixSupport: bool, needsManualSupport: bool} */
    public function overview(School $school, int $balance, ?int $publishedCourseId): array
    {
        $query = $school->courses()->where('status', '!=', 'archived')
            ->select(['courses.id', 'status', 'licensing_import_pending'])
            ->withCount('courseLicenses')
            ->withExists([
                'contents as has_paid_content' => fn (Builder $contents): Builder => $contents->where('status', 'published')->where('access_level', 'paid'),
                'courseLicenses as blocked' => fn (Builder $links): Builder => $links->whereHas('schoolLicense', fn (Builder $license): Builder => $license->commerciallyBlocked()),
                'plans as has_external' => fn (Builder $plans): Builder => $plans->where('checkout_mode', 'external'),
                'plans as has_pix' => fn (Builder $plans): Builder => $plans->where('checkout_mode', 'pix'),
                'plans as has_manual' => fn (Builder $plans): Builder => $plans->where('checkout_mode', 'manual')
                    ->where(fn (Builder $state): Builder => $state->where('plans.status', 'active')->orWhere('courses.status', 'draft')),
                'plans as has_payment' => fn (Builder $plans): Builder => $this->configured($plans),
                'plans as has_checkout' => fn (Builder $plans): Builder => $this->configured($plans)->where('status', 'active'),
                'plans as active_pix' => fn (Builder $plans): Builder => $plans->where('status', 'active')->where('checkout_mode', 'pix')->where('pix_code', '!=', '')->where('price_cents', '>', 0),
            ]);

        $summary = DB::query()->fromSub($query->toBase(), 'overview')
            ->where('licensing_import_pending', false)->where('blocked', false)
            ->selectRaw("count(case when status = 'published' then 1 end) as listed")
            ->selectRaw("max(case when status = 'published' and active_pix then 1 else 0 end) as has_pix")
            ->selectRaw("max(case when active_pix or (status = 'draft' and has_pix) then 1 else 0 end) as needs_pix_support")
            ->selectRaw("max(case when status = 'published' and has_manual then 1 else 0 end) as has_manual")
            ->selectRaw("max(case when status = 'published' and (has_checkout or has_manual) then course_licenses_count end) as required_credits")
            ->selectRaw("max(case when status = 'published' and not has_checkout and not has_manual and (has_external or has_pix or has_paid_content) then id end) as payment_id")
            ->selectRaw("max(case when status = 'draft' then id end) as draft_id")
            ->first();

        $query->addSelect(['courses.title', 'courses.slug', 'courses.cover_design', 'courses.cover_path'])
            ->withCoverCounts()
            ->when($publishedCourseId, fn (Builder $query, int $id): Builder => $query->orderByRaw('case when courses.id = ? then 0 else 1 end', [$id]))
            ->latest('id');
        $courses = (clone $query)->paginate(12);

        $nextId = $summary->payment_id ?? $summary->draft_id;
        $nextCourse = $nextId ? ($courses->getCollection()->find($nextId) ?? $query->find($nextId)) : null;
        $failedImports = DB::table('licensing_imports as i')->join('courses as c', 'c.id', '=', 'i.course_id')
            ->where('i.licensee_school_id', $school->id)->where('c.school_id', $school->id)
            ->where('c.licensing_import_pending', true)->where('c.status', '!=', 'archived')
            ->where('i.state', 'failed')->pluck('i.course_id');

        foreach ($courses as $course) {
            $course->import_failed = $failedImports->contains($course->id);
        }

        return [
            'courses' => $courses,
            'nextCourse' => $nextCourse,
            'failedImport' => $failedImports->isNotEmpty(),
            'listed' => (int) $summary->listed,
            'needsCredits' => (int) $summary->required_credits > max(0, $balance),
            'hasPix' => (bool) $summary->has_pix,
            'needsPixSupport' => $summary->needs_pix_support && ! $school->supportWhatsapp(),
            'needsManualSupport' => $summary->has_manual && ! $school->supportWhatsapp(),
        ];
    }

    private function configured(Builder $plans): Builder
    {
        return $plans->where('price_cents', '>', 0)->where(fn (Builder $query): Builder => $query
            ->where(fn (Builder $plan): Builder => $plan->where('checkout_mode', 'external')->where('checkout_url', '!=', ''))
            ->orWhere(fn (Builder $plan): Builder => $plan->where('checkout_mode', 'pix')->where('pix_code', '!=', '')));
    }
}
