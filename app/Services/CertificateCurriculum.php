<?php

namespace App\Services;

use App\Models\Content;
use App\Models\Course;
use App\Models\Module;
use Illuminate\Database\Eloquent\Builder;

class CertificateCurriculum
{
    /** @return Builder<Content> */
    public function eligible(Course $course): Builder
    {
        return Content::where('contents.school_id', $course->school_id)->where('contents.course_id', $course->id)
            ->where('contents.status', 'published')->where('contents.type', 'video');
    }

    /** @return Builder<Content> */
    public function enrollmentCount(Course $course): Builder
    {
        return $this->eligible($course)->selectRaw('count(distinct contents.id)')
            ->join('content_plan', 'content_plan.content_id', '=', 'contents.id')
            ->where('content_plan.school_id', $course->school_id)->where('content_plan.course_id', $course->id)
            ->whereColumn('content_plan.plan_id', 'enrollments.plan_id');
    }

    public function text(Course $course, int $planId): string
    {
        return $this->eligible($course)->whereHas('plans', fn (Builder $query): Builder => $query
            ->where('plans.id', $planId)->where('plans.school_id', $course->school_id)->where('plans.course_id', $course->id)
            ->where('content_plan.school_id', $course->school_id)->where('content_plan.course_id', $course->id))
            ->orderByRaw('case when contents.module_id is null then 0 else 1 end')
            ->orderBy(Module::select('sort_order')->whereColumn('modules.id', 'contents.module_id')
                ->where('modules.school_id', $course->school_id)->where('modules.course_id', $course->id))
            ->orderBy('contents.module_id')->orderBy('contents.sort_order')->orderBy('contents.id')
            ->pluck('contents.title')->implode("\n");
    }
}
