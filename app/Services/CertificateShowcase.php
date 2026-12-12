<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Plan;
use Illuminate\Support\Collection;

class CertificateShowcase
{
    public function __construct(private CertificateCurriculum $curriculum) {}

    /**
     * @param  Collection<int, Certificate>  $certificates
     * @param  Collection<int, Plan>  $plans
     * @return Collection<int, array{certificate: Certificate, label: string, plans: Collection, curricula: array}>
     */
    public function options(Course $course, Collection $certificates, Collection $plans): Collection
    {
        $plans = $plans->filter(fn (Plan $plan): bool => $plan->status === 'active'
            && (int) $plan->school_id === (int) $course->school_id && (int) $plan->course_id === (int) $course->id);
        $certificates = $certificates->filter(fn (Certificate $certificate): bool => $certificate->status === 'published'
            && (int) $certificate->school_id === (int) $course->school_id && (int) $certificate->course_id === (int) $course->id
            && $plans->contains(fn (Plan $plan): bool => $plan->certificates->contains('id', $certificate->id)));
        $grades = $certificates->contains('template_mode', 'school_default')
            ? $this->curriculum->forPlans($course, $plans->pluck('id')->all()) : [];

        $certificates = $certificates->sortBy([['sort_order', 'asc'], ['id', 'asc']]);

        $plans = $plans->sortBy([['sort_order', 'asc'], ['id', 'asc']]);

        return $certificates->map(function (Certificate $certificate) use ($certificates, $plans, $grades): array {
            $matchingPlans = $plans->filter(fn (Plan $plan): bool => $plan->certificates->contains('id', $certificate->id))->values();
            $curricula = $certificate->template_mode === 'school_default'
                ? $matchingPlans->filter(fn (Plan $plan): bool => filled($grades[$plan->id] ?? ''))
                    ->map(fn (Plan $plan): array => ['plan' => $plan->name, 'text' => $grades[$plan->id]])->values()->all()
                : (filled($certificate->curriculum_text) ? [['plan' => null, 'text' => $certificate->curriculum_text]] : []);
            $label = $certificate->hours.' horas';
            if ($certificates->where('hours', $certificate->hours)->count() > 1) {
                $label = $certificate->title.' — '.$label;
            }

            return ['certificate' => $certificate, 'label' => $label, 'plans' => $matchingPlans, 'curricula' => $curricula];
        })->values();
    }
}
