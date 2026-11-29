<?php

namespace App\Services;

use App\Models\Course;
use App\Models\SchoolStorageSetting;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class CourseDuplication
{
    public function duplicate(Course $source): Course
    {
        Gate::authorize('update', $source);
        $created = [];
        $settings = null;
        $storage = app(SchoolStorage::class);
        $files = app(CourseFiles::class);
        try {
            return $storage->serialized($source->school_id, function () use ($source, $storage, $files, &$settings, &$created): Course {
                $source = Course::lockForUpdate()->findOrFail($source->id);
                $source->load(['modules', 'contents', 'certificates', 'plans.certificates']);
                $copy = $source->replicate(['bar_plan_id', 'recommended_plan_id']);
                $copy->title = $source->title.' (cópia)';
                $copy->title = Str::limit($copy->title, 255, '');
                $copy->slug = Str::limit($source->slug, 125, '').'-copia-'.Str::lower(Str::random(8));
                $copy->status = 'draft';
                $copy->cover_path = null;
                $copy->requires_commercial_review = true;
                $copy->save();
                $copyFile = function (?string $path) use ($source, $copy, $files, $storage, &$settings, &$created): ?string {
                    if (! $path) {
                        return null;
                    }
                    if (! $storage->authorizedPath($path, $files->prefix($source))) {
                        throw ValidationException::withMessages(['file' => 'O arquivo não pertence ao curso de origem.']);
                    }

                    $settings ??= $storage->requireSettings($source->school_id);
                    $disk = $storage->disk($settings);
                    $new = $files->prefix($copy).'copies/'.Str::uuid().'.'.pathinfo($path, PATHINFO_EXTENSION);
                    $created[] = $new;
                    if (! $storage->perform(fn () => $disk->copy($path, $new))) {
                        throw new MediaUnavailable;
                    }

                    return $new;
                };
                $moduleIds = [];
                $certificateIds = [];
                $planIds = [];
                foreach ($source->modules as $module) {
                    $item = $module->replicate();
                    $item->course_id = $copy->id;
                    $item->save();
                    $moduleIds[$module->id] = $item->id;
                }
                foreach ($source->contents as $content) {
                    $item = $content->replicate();
                    $item->course_id = $copy->id;
                    $item->module_id = $content->module_id ? $moduleIds[$content->module_id] : null;
                    $item->pdf_path = $copyFile($content->pdf_path);
                    $item->save();
                }
                foreach ($source->certificates as $certificate) {
                    $item = $certificate->replicate();
                    $item->course_id = $copy->id;
                    $item->model_images = array_map(function (array $image) use ($copyFile): array {
                        $image['path'] = $copyFile($image['path']);

                        return $image;
                    }, $certificate->modelImages());
                    $item->save();
                    $certificateIds[$certificate->id] = $item->id;
                }
                foreach ($source->plans as $plan) {
                    $item = $plan->replicate();
                    $item->course_id = $copy->id;
                    $item->save();
                    $planIds[$plan->id] = $item->id;
                    $links = [];
                    foreach ($plan->certificates as $certificate) {
                        $links[$certificateIds[$certificate->id]] = ['school_id' => $copy->school_id, 'course_id' => $copy->id];
                    }
                    $item->certificates()->sync($links);
                }
                $copy->cover_path = $copyFile($source->cover_path);
                $copy->bar_plan_id = $planIds[$source->bar_plan_id] ?? null;
                $copy->recommended_plan_id = $planIds[$source->recommended_plan_id] ?? null;
                $copy->save();
                Log::info('Curso duplicado', ['source_course_id' => $source->id, 'course_id' => $copy->id, 'school_id' => $copy->school_id, 'user_id' => auth()->id()]);

                return $copy->unsetRelations();
            });
        } catch (Throwable $exception) {
            if ($settings instanceof SchoolStorageSetting && $created !== []) {
                try {
                    $storage->deleteUncommitted($source->school_id, $settings->version, $created);
                } catch (Throwable) {
                    Log::warning('Falha ao limpar arquivos de uma cópia incompleta', ['school_id' => $source->school_id]);
                }
            }

            if ($exception instanceof MediaUnavailable) {
                throw ValidationException::withMessages(['file' => MediaUnavailable::MESSAGE]);
            }

            throw $exception;
        }
    }
}
