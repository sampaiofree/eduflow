<?php

namespace App\Services;

use App\Models\Content;
use App\Models\Course;
use App\Models\CourseRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CourseOrdering
{
    public function move(CourseRecord $record, string $direction): void
    {
        $course = Course::findOrFail($record->course_id);
        Gate::authorize('update', $course);
        abort_unless(in_array($direction, ['up', 'down'], true), 422);
        DB::transaction(function () use ($course, $record, $direction): void {
            Course::lockForUpdate()->findOrFail($course->id);
            $query = $record::where('course_id', $course->id);
            if ($record->type) {
                $query->where('type', $record->type);
            }
            if ($record instanceof Content) {
                $query->where('module_id', $record->module_id);
            }
            $items = $query->orderBy('sort_order')->orderBy('id')->get();
            $index = $items->search(fn ($item): bool => $item->id === $record->id);
            $other = $direction === 'up' ? $index - 1 : $index + 1;
            if ($index === false || $other < 0 || $other >= $items->count()) {
                return;
            }
            $swap = $items[$other];
            $items[$other] = $items[$index];
            $items[$index] = $swap;
            foreach ($items as $i => $item) {
                $item->update(['sort_order' => $i + 1]);
            }
        });
    }

    public function reorder(Course $course, string $class, array $ids, ?string $type = null, ?int $moduleId = null): void
    {
        Gate::authorize('update', $course);
        DB::transaction(function () use ($course, $class, $ids, $type, $moduleId): void {
            Course::lockForUpdate()->findOrFail($course->id);
            $query = $class::where('course_id', $course->id)->where('school_id', $course->school_id);
            if ($type) {
                $query->where('type', $type);
            }
            if ($class === Content::class) {
                $query->where('module_id', $moduleId);
            }
            $records = $query->get()->keyBy('id');
            if (count(array_unique($ids)) !== $records->count() || array_diff($ids, $records->keys()->all())) {
                throw ValidationException::withMessages(['order' => 'Reordene somente os itens deste grupo.']);
            }
            foreach ($ids as $order => $id) {
                $records[$id]->update(['sort_order' => $order + 1]);
            }
        });
    }
}
