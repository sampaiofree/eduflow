<?php

namespace App\Services;

use App\Models\Plan;

class PlanUpsell
{
    public function __construct(private PlanContentTotals $contentTotals) {}

    public function offer(Plan $source): ?array
    {
        if ($source->checkout_mode === 'manual' || ! $source->upsell_enabled || $source->status !== 'active' || ! $this->validCheckout($source->checkout_url)) {
            return null;
        }
        $target = Plan::where('school_id', $source->school_id)->where('course_id', $source->course_id)->where('status', 'active')->with(['certificates' => fn ($query) => $query->where('status', 'published')->orderBy('sort_order')->orderBy('id')])->find($source->upsell_plan_id);
        if (! $target || $target->id === $source->id || $target->price_cents <= $source->price_cents || ! $this->validCheckout($target->checkout_url)) {
            return null;
        }

        if (! app(LicenseBalance::class)->admitsNewEnrollments($source->course) || ! app(LicensedCourseComposition::class)->planEligible($source, true) || ! app(LicensedCourseComposition::class)->planEligible($target, true)) {
            return null;
        }
        $source->load('certificates');
        $totals = $this->contentTotals->forCourse($source->course);
        $comparison = fn (Plan $plan): array => [
            'totals' => $totals[$plan->id],
            'benefits' => $plan->benefits ?? [],
            'certificates' => $plan->certificates->where('status', 'published')->sortBy([['sort_order', 'asc'], ['id', 'asc']])
                ->map(fn ($certificate): array => ['title' => $certificate->title, 'hours' => $certificate->hours])->values()->all(),
        ];

        return ['source_comparison' => $comparison($source), 'target_comparison' => $comparison($target), 'school_id' => $source->school_id, 'course_id' => $source->course_id, 'source_id' => $source->id, 'source_name' => $source->name, 'source_price' => $source->price_cents, 'source_checkout' => $source->checkout_url, 'target_id' => $target->id, 'target_name' => $target->name, 'target_price' => $target->price_cents, 'target_checkout' => $target->checkout_url, 'difference' => $target->price_cents - $source->price_cents, 'benefits' => $target->benefits ?? [], 'certificates' => $target->certificates->map(fn ($certificate): string => 'Certificado '.$certificate->title.' — '.$certificate->hours.'h')->all(), 'delivery_info' => $target->delivery_info];
    }

    public function validCheckout(?string $url): bool
    {
        $parts = parse_url($url ?? '');

        return filter_var($url, FILTER_VALIDATE_URL) && ($parts['scheme'] ?? null) === 'https' && isset($parts['host']) && ! isset($parts['user']) && ! isset($parts['pass']) && ! preg_match('/[\x00-\x20\x7f]/', $url ?? '');
    }
}
