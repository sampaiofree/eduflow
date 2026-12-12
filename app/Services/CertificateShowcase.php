<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Plan;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CertificateShowcase
{
    public function __construct(private CertificateCurriculum $curriculum) {}

    /**
     * @param  Collection<int, Certificate>  $certificates
     * @param  Collection<int, Plan>  $plans
     * @return Collection<int, array{title: string, options: Collection}>
     */
    public function groups(Course $course, Collection $certificates, Collection $plans): Collection
    {
        $plans = $plans->filter(fn (Plan $plan): bool => $plan->status === 'active'
            && (int) $plan->school_id === (int) $course->school_id && (int) $plan->course_id === (int) $course->id);
        $certificates = $certificates->filter(fn (Certificate $certificate): bool => $certificate->status === 'published'
            && (int) $certificate->school_id === (int) $course->school_id && (int) $certificate->course_id === (int) $course->id
            && $plans->contains(fn (Plan $plan): bool => $plan->certificates->contains('id', $certificate->id)));
        $certificates->loadMissing(['formation' => fn (Builder $query): Builder => $query->where('school_id', $course->school_id)->where('course_id', $course->id)]);
        $grades = $certificates->contains('template_mode', 'school_default')
            ? $this->curriculum->forPlans($course, $plans->pluck('id')->all()) : [];

        return $certificates->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->groupBy(fn (Certificate $certificate): string => $certificate->formation ? 'formation:'.$certificate->formation_id : 'certificate:'.$certificate->id)
            ->map(function (Collection $certificates) use ($plans, $grades): array {
                $hourCounts = $certificates->countBy('hours');

                return [
                    'title' => $certificates->first()->formation?->name ?? $certificates->first()->title,
                    'options' => $certificates->map(function (Certificate $certificate) use ($plans, $grades, $hourCounts): array {
                        $matchingPlans = $plans->filter(fn (Plan $plan): bool => $plan->certificates->contains('id', $certificate->id))->values();
                        $curricula = $certificate->template_mode === 'school_default'
                            ? $matchingPlans->map(fn (Plan $plan): array => ['plan' => $plan->name, 'text' => $grades[$plan->id] ?? ''])->filter(fn (array $grade): bool => filled($grade['text']))->values()->all()
                            : (filled($certificate->curriculum_text) ? [['plan' => null, 'text' => $certificate->curriculum_text]] : []);

                        return ['certificate' => $certificate, 'label' => $certificate->hours.' horas'.($hourCounts[$certificate->hours] > 1 ? ' — '.$certificate->title : ''), 'plans' => $matchingPlans, 'curricula' => $curricula];
                    })->values(),
                ];
            })->values();
    }
}
