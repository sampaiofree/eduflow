<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Course;

class CourseData
{
    public const TABS = ['apostilas' => 'Apostilas', 'aulas' => 'Aulas', 'certificados' => 'Certificados', 'planos' => 'Planos'];

    public function get(Course $course, bool $preview = false, bool $offers = true): array
    {
        $course->load(['school', 'modules' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'), 'contents' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'), 'plans' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'), 'plans.certificates' => fn ($q) => $q->where('status', 'published')->orderBy('sort_order')->orderBy('id'), 'certificates' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'), 'certificates.plans']);
        $contents = $preview ? $course->contents : $course->contents->where('status', 'published');
        $plans = $course->plans->where('status', 'active')->values();
        $certificates = $course->certificates->filter(fn (Certificate $c): bool => ($preview || $c->status === 'published') && $c->plans->contains('status', 'active'))->values();
        if (! $offers) {
            $plans = $plans->take(0);
        }
        $tabs = [];
        if ($contents->contains('type', 'pdf')) {
            $tabs['apostilas'] = self::TABS['apostilas'];
        }
        if ($contents->contains('type', 'video')) {
            $tabs['aulas'] = self::TABS['aulas'];
        }
        if ($certificates->isNotEmpty()) {
            $tabs['certificados'] = self::TABS['certificados'];
        }
        if ($plans->isNotEmpty()) {
            $tabs['planos'] = self::TABS['planos'];
        }
        $barPlan = $plans->firstWhere('id', $course->bar_plan_id) ?? $plans->first();
        $barHeadline = $course->bar_headline ?? Course::DEFAULT_BAR_HEADLINE;
        $barButtonText = $course->bar_button_text ?? Course::DEFAULT_BAR_BUTTON_TEXT;
        $planPageIntroduction = $course->planPageIntroduction();
        $certificatePageIntroduction = $course->certificatePageIntroduction();

        return compact('course', 'contents', 'plans', 'certificates', 'tabs', 'barPlan', 'barHeadline', 'barButtonText', 'planPageIntroduction', 'certificatePageIntroduction', 'preview') + ['school' => $course->school, 'modules' => $course->modules, 'brandInk' => app(BrandColor::class)->onSurface($course->school->primary_color), 'ctaInk' => app(BrandColor::class)->onSurface($course->school->cta_color), 'brandForeground' => app(BrandColor::class)->foreground($course->school->primary_color), 'ctaForeground' => app(BrandColor::class)->foreground($course->school->cta_color)];
    }
}
