<?php

namespace App\Services;

use App\Models\Content;
use App\Models\Course;
use App\Models\CourseRecord;
use App\Models\Module;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CourseOrdering
{
    /** @param list<int|string> $contentIds */
    public function moveToModule(Course $course, array $contentIds, string $type, ?int $moduleId): int
    {
        Gate::authorize('update', $course);
        Validator::make(['content_ids' => $contentIds, 'type' => $type, 'module_id' => $moduleId], [
            'content_ids' => 'required|array|list|min:1',
            'content_ids.*' => 'required|integer|min:1',
            'type' => 'required|in:pdf,video',
            'module_id' => 'nullable|integer|min:1',
        ])->validate();
        $contentIds = array_values(array_unique($contentIds));

        return DB::transaction(function () use ($course, $contentIds, $type, $moduleId): int {
            $locked = Course::lockForUpdate()->findOrFail($course->id);
            Gate::authorize('update', $locked);
            if ($moduleId !== null && ! $locked->modules()->where('school_id', $locked->school_id)->where('type', $type)->whereKey($moduleId)->exists()) {
                throw ValidationException::withMessages(['module_id' => 'Selecione um módulo deste curso e tipo de conteúdo.']);
            }
            $contents = $locked->contents()->where('school_id', $locked->school_id)->where('type', $type)->whereKey($contentIds)
                ->orderByRaw('contents.module_id is null')
                ->orderBy(Module::select('sort_order')->whereColumn('modules.id', 'contents.module_id'))
                ->orderBy('module_id')->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get();
            if ($contents->count() !== count($contentIds)) {
                throw ValidationException::withMessages(['content_ids' => 'Selecione somente conteúdos deste curso e tipo.']);
            }
            $lastOrder = (int) $locked->contents()->where('type', $type)->where('module_id', $moduleId)->max('sort_order');
            $moved = 0;
            foreach ($contents as $content) {
                if ($content->module_id === $moduleId) {
                    continue;
                }
                $content->update(['module_id' => $moduleId, 'sort_order' => ++$lastOrder]);
                $moved++;
            }
            Log::info('Conteúdos movidos para módulo', ['school_id' => $locked->school_id, 'course_id' => $locked->id, 'content_ids' => $contentIds, 'module_id' => $moduleId, 'moved' => $moved, 'user_id' => auth()->id()]);

            return $moved;
        });
    }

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
