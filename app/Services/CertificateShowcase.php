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
     * @return Collection<int, array{title: string, plan: Plan, options: Collection}>
     */
    public function groups(Course $course, Collection $certificates, Collection $plans): Collection
    {
        $plans = $plans->filter(fn (Plan $plan): bool => $plan->status === 'active'
            && (int) $plan->school_id === (int) $course->school_id && (int) $plan->course_id === (int) $course->id);
        $certificates = $certificates->filter(fn (Certificate $certificate): bool => $certificate->status === 'published'
            && (int) $certificate->school_id === (int) $course->school_id && (int) $certificate->course_id === (int) $course->id
            && $plans->contains(fn (Plan $plan): bool => $plan->certificates->contains('id', $certificate->id)));
        $grades = $certificates->contains('template_mode', 'school_default')
            ? $this->curriculum->forPlans($course, $plans->pluck('id')->all()) : [];

        $certificates = $certificates->sortBy([['sort_order', 'asc'], ['id', 'asc']]);

        return $plans->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->map(function (Plan $plan) use ($certificates, $grades): array {
                $included = $certificates->filter(fn (Certificate $certificate): bool => $plan->certificates->contains('id', $certificate->id));

                return [
                    'title' => $plan->name,
                    'plan' => $plan,
                    'options' => $included->map(function (Certificate $certificate) use ($plan, $grades): array {
                        $curricula = $certificate->template_mode === 'school_default'
                            ? (filled($grades[$plan->id] ?? '') ? [['plan' => $plan->name, 'text' => $grades[$plan->id]]] : [])
                            : (filled($certificate->curriculum_text) ? [['plan' => null, 'text' => $certificate->curriculum_text]] : []);

                        return ['certificate' => $certificate, 'label' => $certificate->title.' — '.$certificate->hours.' horas', 'plans' => collect([$plan]), 'curricula' => $curricula];
                    })->values(),
                ];
            })->filter(fn (array $group): bool => $group['options']->isNotEmpty())->values();
    }
}
