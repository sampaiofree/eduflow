<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Contracts\Database\Eloquent\Builder;

class CourseData
{
    public function __construct(private PlanContentTotals $contentTotals) {}

    public const TABS = ['apostilas' => 'Apostilas', 'aulas' => 'Aulas', 'certificados' => 'Certificados', 'planos' => 'Planos'];

    public function get(Course $course, bool $preview = false, bool $offers = true, array $acquiredCertificateIds = [], array $issuedCertificateIds = []): array
    {
        $course->loadMissing('school');
        $course->load([
            'modules' => fn (Builder $query): Builder => $query->orderBy('sort_order')->orderBy('id'),
            'contents' => fn (Builder $query): Builder => $query->when(! $preview, fn (Builder $query): Builder => $query->where('status', 'published'))->orderBy('sort_order')->orderBy('id'),
            'plans' => fn (Builder $query): Builder => $query->where('school_id', $course->school_id)->where('status', 'active')->orderBy('sort_order')->orderBy('id'),
            'plans.certificates' => fn (Builder $query): Builder => $query->where('certificates.school_id', $course->school_id)->where('certificates.course_id', $course->id)
                ->where('certificate_plan.school_id', $course->school_id)->where('certificate_plan.course_id', $course->id)
                ->where('status', 'published')->orderBy('sort_order')->orderBy('id'),
            'certificates' => fn (Builder $query): Builder => $query
                ->where('school_id', $course->school_id)
                ->where(function (Builder $query) use ($course, $acquiredCertificateIds, $issuedCertificateIds): void {
                    $query->where(function (Builder $query) use ($course, $acquiredCertificateIds): void {
                        $query->where('status', 'published')
                            ->where(fn (Builder $query): Builder => $query->whereHas('plans', fn (Builder $plans): Builder => $plans->where('plans.school_id', $course->school_id)->where('plans.course_id', $course->id)
                                ->where('certificate_plan.school_id', $course->school_id)->where('certificate_plan.course_id', $course->id)->where('status', 'active'))
                                ->orWhereIn('id', $acquiredCertificateIds));
                    })->orWhereIn('id', $issuedCertificateIds);
                })->orderBy('sort_order')->orderBy('id'),
        ]);
        $contents = $course->contents;
        $plans = $offers ? $course->plans : $course->plans->take(0);
        $certificates = $course->certificates;
        foreach ($certificates as $certificate) {
            $certificate->setRelation('course', $course)->setRelation('school', $course->school);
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
        $barPlan = $course->commercial_bar_enabled ? ($plans->firstWhere('id', $course->bar_plan_id) ?? $plans->first()) : null;
        $barHeadline = $course->bar_headline ?? Course::DEFAULT_BAR_HEADLINE;
        $barButtonText = $course->bar_button_text ?? Course::DEFAULT_BAR_BUTTON_TEXT;
        $planPageIntroduction = $course->planPageIntroduction();
        $certificatePageIntroduction = $course->certificatePageIntroduction();
        $planContentTotals = $this->contentTotals->forCourse($course);

        return compact('course', 'contents', 'plans', 'certificates', 'tabs', 'barPlan', 'barHeadline', 'barButtonText', 'planPageIntroduction', 'certificatePageIntroduction', 'planContentTotals', 'preview') + ['school' => $course->school, 'modules' => $course->modules, 'brandInk' => app(BrandColor::class)->onSurface($course->school->primary_color), 'ctaInk' => app(BrandColor::class)->onSurface($course->school->cta_color), 'brandForeground' => app(BrandColor::class)->foreground($course->school->primary_color), 'ctaForeground' => app(BrandColor::class)->foreground($course->school->cta_color)];
    }
}
