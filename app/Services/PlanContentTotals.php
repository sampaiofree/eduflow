<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class PlanContentTotals
{
    /** @return array<int, array{video: int, pdf: int}> */
    public function forCourse(Course $course): array
    {
        $freeCounts = $course->contents()->where('school_id', $course->school_id)
            ->where('status', 'published')->whereIn('access_level', ['public', 'registered'])
            ->where(fn (Builder $query): Builder => $query->where('type', 'video')
                ->orWhereIn('material_format', CourseAccess::FREE_MATERIAL_FORMATS))
            ->select('type')->selectRaw('COUNT(DISTINCT id) as total')->groupBy('type')->pluck('total', 'type');

        $paidCounts = DB::table('plans')
            ->where('plans.school_id', $course->school_id)->where('plans.course_id', $course->id)
            ->leftJoin('content_plan', function (JoinClause $join): void {
                $join->on('content_plan.plan_id', '=', 'plans.id')
                    ->on('content_plan.school_id', '=', 'plans.school_id')
                    ->on('content_plan.course_id', '=', 'plans.course_id');
            })
            ->leftJoin('contents', function (JoinClause $join): void {
                $join->on('contents.id', '=', 'content_plan.content_id')
                    ->on('contents.school_id', '=', 'plans.school_id')
                    ->on('contents.course_id', '=', 'plans.course_id')
                    ->where('contents.status', 'published')->where('contents.access_level', 'paid');
            })
            ->select('plans.id', 'contents.type')->selectRaw('COUNT(DISTINCT contents.id) as total')
            ->groupBy('plans.id', 'contents.type')->get();

        $totals = [];
        foreach ($paidCounts as $count) {
            $totals[$count->id] ??= ['video' => (int) ($freeCounts['video'] ?? 0), 'pdf' => (int) ($freeCounts['pdf'] ?? 0)];
            if (in_array($count->type, ['video', 'pdf'], true)) {
                $totals[$count->id][$count->type] += (int) $count->total;
            }
        }

        return $totals;
    }
}
