<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Content;
use App\Models\Course;
use App\Models\CourseRecord;
use App\Models\Module;
use App\Models\Plan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CourseRecordWriter
{
    public function validateRecord(CourseRecord $record, bool $validateStoredMedia = false): void
    {
        $course = Course::find($record->course_id);
        if (! $course || (int) $record->school_id !== (int) $course->school_id) {
            throw ValidationException::withMessages(['course_id' => 'O registro deve pertencer à mesma escola e curso.']);
        }
        if ($record->exists && ($record->isDirty('school_id') || $record->isDirty('course_id'))) {
            throw ValidationException::withMessages(['course_id' => 'Não é permitido transferir este registro para outro curso.']);
        }
        $rules = ['sort_order' => 'required|integer|min:0'];
        if ($record instanceof Content || $record instanceof Module) {
            $rules += ['type' => 'required|in:pdf,video', 'title' => 'required|string|max:255'];
            if ($record->exists && $record->isDirty('type')) {
                throw ValidationException::withMessages(['type' => 'O tipo não pode ser alterado.']);
            }
        }
        if ($record instanceof Content) {
            $rules += ['status' => 'required|in:draft,published', 'is_free' => 'required|boolean', 'description' => 'nullable|string|max:10000'];
            if ($record->module_id && ! $course->modules()->whereKey($record->module_id)->where('type', $record->type)->exists()) {
                throw ValidationException::withMessages(['module_id' => 'Selecione um módulo deste curso e tipo de conteúdo.']);
            }
            if (! $record->is_free) {
                $record->pdf_path = null;
                $record->video_url = null;
            }
            if ($record->type === 'pdf') {
                $record->video_url = null;
            } else {
                $record->pdf_path = null;
            }
            if ($record->pdf_path && ($validateStoredMedia || $record->isDirty('pdf_path') || ($record->isDirty('status') && $record->status === 'published'))) {
                app(CourseFiles::class)->validatePath($record->pdf_path, $course, 'pdf');
            }
            if ($record->is_free && $record->status === 'published' && (($record->type === 'pdf' && ! $record->pdf_path) || ($record->type === 'video' && ! app(VideoUrl::class)->embed($record->video_url)))) {
                throw ValidationException::withMessages(['status' => 'Conteúdo gratuito publicado exige PDF ou URL de vídeo válida.']);
            }
            if ($record->video_url && ! app(VideoUrl::class)->embed($record->video_url)) {
                throw ValidationException::withMessages(['video_url' => 'Use uma URL HTTPS válida do YouTube ou Vimeo.']);
            }
            if ($record->exists && $record->isDirty('pdf_path')) {
                $record->file_version = (int) $record->getOriginal('file_version') + 1;
            }
        }
        if ($record instanceof Certificate) {
            $rules += ['title' => 'required|string|max:255', 'hours' => 'required|integer|min:1|max:100000', 'status' => 'required|in:draft,published', 'description' => 'nullable|string|max:10000', 'requirements' => 'nullable|string|max:10000'];
            $this->validateCertificateImages($record, $course, $validateStoredMedia);
        }
        if ($record instanceof Plan) {
            $rules += ['name' => 'required|string|max:255', 'subtitle' => 'nullable|string|max:255', 'price_cents' => 'required|integer|min:1|max:999999999', 'benefits' => 'nullable|array|max:50', 'benefits.*' => 'required|string|max:500', 'status' => 'required|in:active,inactive', 'button_text' => 'required|string|max:100', 'highlight_text' => 'required|string|max:100', 'delivery_info' => 'nullable|string|max:10000', 'checkout_url' => ['nullable', 'url:https', 'max:2048']];
            if ($record->status === 'active' && $record->checkout_url && ! $record->delivery_info) {
                throw ValidationException::withMessages(['delivery_info' => 'Informe onde e em quais condições o produto será entregue.']);
            }
            $parts = parse_url($record->checkout_url ?? '');
            if (isset($parts['user']) || isset($parts['pass']) || preg_match('/[\x00-\x20]/', $record->checkout_url ?? '')) {
                throw ValidationException::withMessages(['checkout_url' => 'Use uma URL HTTPS sem credenciais ou caracteres de controle.']);
            }
        }
        $attributes = $record->getAttributes();
        if ($record instanceof Plan) {
            $attributes['benefits'] = $record->benefits;
        }
        Validator::make($attributes, $rules)->validate();
    }

    private function validateCertificateImages(Certificate $certificate, Course $course, bool $validateStoredMedia): void
    {
        Validator::make(['model_images' => $certificate->model_images], [
            'model_images' => ['nullable', 'array', 'list', 'max:'.Certificate::MAX_MODEL_IMAGES],
            'model_images.*' => ['required', 'array:path,label'],
            'model_images.*.path' => ['required', 'string', 'max:255', 'distinct:strict'],
            'model_images.*.label' => ['nullable', 'string', 'max:'.Certificate::MAX_IMAGE_LABEL_LENGTH],
        ])->validate();

        $images = $certificate->modelImages();
        if ($certificate->status === 'published' && ($images === [] || ! $certificate->requirements)) {
            throw ValidationException::withMessages(['status' => 'Informe pelo menos uma imagem do modelo e os requisitos reais de certificação.']);
        }

        $files = app(CourseFiles::class);
        if ($validateStoredMedia || $certificate->isDirty(['model_images', 'model_image_path']) || ($certificate->isDirty('status') && $certificate->status === 'published')) {
            foreach ($images as $image) {
                $files->validatePath($image['path'], $course, 'image');
            }
        }

        if ($certificate->model_images !== null) {
            $certificate->model_image_path = $images[0]['path'] ?? null;
        }
    }

    /** @param class-string<CourseRecord> $class */
    public function save(Course $course, string $class, array $data, ?CourseRecord $record = null): CourseRecord
    {
        Gate::authorize('update', $course);
        abort_unless(in_array($class, [Content::class, Module::class, Certificate::class, Plan::class], true), 422);

        return app(CourseFiles::class)->withUploads($course, function (callable $store) use ($course, $class, $data, $record): CourseRecord {
            $locked = Course::lockForUpdate()->findOrFail($course->id);
            if ($record) {
                abort_unless($record instanceof $class && (int) $record->course_id === (int) $locked->id && (int) $record->school_id === (int) $locked->school_id, 404);
                $record = $record->fresh() ?? abort(404);
            }
            $certificateIds = $data['certificate_ids'] ?? null;
            $planIds = $data['plan_ids'] ?? null;
            unset($data['school_id'],$data['course_id'],$data['certificate_ids'],$data['plan_ids'],$data['file_version']);
            if (! $record) {
                $record = new $class;
                if (! isset($data['sort_order'])) {
                    $query = $class::where('course_id', $locked->id);
                    if (isset($data['type'])) {
                        $query->where('type', $data['type']);
                    }
                    if ($class === Content::class) {
                        $query->where('module_id', $data['module_id'] ?? null);
                    }
                    $data['sort_order'] = (int) $query->max('sort_order') + 1;
                }
                $record->school_id = $locked->school_id;
                $record->course_id = $locked->id;
            }
            if ($record instanceof Content && ($data['pdf_path'] ?? null) instanceof UploadedFile) {
                if (($data['type'] ?? $record->type) !== 'pdf' || ! ($data['is_free'] ?? $record->is_free)) {
                    throw ValidationException::withMessages(['pdf_path' => 'Somente apostilas gratuitas podem receber um arquivo.']);
                }
                $data['pdf_path'] = $store($data['pdf_path'], 'pdfs');
            }
            if ($record instanceof Certificate && isset($data['model_images'])) {
                Validator::make($data, [
                    'model_images' => ['array', 'list', 'max:'.Certificate::MAX_MODEL_IMAGES],
                    'model_images.*' => ['array:path,label'],
                    'model_images.*.label' => ['nullable', 'string', 'max:'.Certificate::MAX_IMAGE_LABEL_LENGTH],
                ])->validate();
                foreach ($data['model_images'] as &$image) {
                    if (($image['path'] ?? null) instanceof UploadedFile) {
                        $image['path'] = $store($image['path'], 'certificates');
                    }
                }
                unset($image);
            }

            $record->fill($data);
            $record->save();
            if ($record instanceof Plan && $certificateIds !== null) {
                $this->sync($locked, $record, 'certificates', Certificate::class, $certificateIds);
            }
            if ($record instanceof Certificate && $planIds !== null) {
                $this->sync($locked, $record, 'plans', Plan::class, $planIds);
            }
            if ($record instanceof Certificate && $record->status === 'published' && ! $record->plans()->where('status', 'active')->exists()) {
                throw ValidationException::withMessages(['plan_ids' => 'Selecione ao menos um plano ativo para publicar este certificado.']);
            }
            if ($record instanceof Plan && $record->status !== 'active') {
                if ((int) $locked->bar_plan_id === (int) $record->id) {
                    $locked->bar_plan_id = null;
                }
                if ((int) $locked->recommended_plan_id === (int) $record->id) {
                    $locked->recommended_plan_id = null;
                }
                $locked->save();
            }
            if ($locked->status === 'published') {
                app(CoursePublishing::class)->assertPublishable($locked);
            }
            Log::info('Registro do curso salvo', ['school_id' => $locked->school_id, 'course_id' => $locked->id, 'record_type' => $class, 'record_id' => $record->id, 'changed_fields' => array_keys($record->getChanges()), 'user_id' => auth()->id()]);

            return $record;
        });
    }

    private function sync(Course $course, CourseRecord $record, string $relation, string $class, array $ids): void
    {
        $ids = array_values(array_unique($ids));
        if ($class::where('course_id', $course->id)->where('school_id', $course->school_id)->whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages([$relation => 'Selecione somente registros deste curso.']);
        }
        $record->$relation()->sync(array_fill_keys($ids, ['school_id' => $course->school_id, 'course_id' => $course->id]));
    }

    public function delete(Course $course, CourseRecord $record): bool
    {
        Gate::authorize('update', $course);
        abort_unless((int) $record->course_id === (int) $course->id && (int) $record->school_id === (int) $course->school_id, 404);
        app(SchoolStorage::class)->serialized($course->school_id, function () use ($course, $record): void {
            $locked = Course::lockForUpdate()->findOrFail($course->id);
            if ($record instanceof Module) {
                $order = (int) $locked->contents()->where('type', $record->type)->whereNull('module_id')->max('sort_order');
                foreach ($record->contents()->orderBy('sort_order')->orderBy('id')->get() as $item) {
                    $item->update(['module_id' => null, 'sort_order' => ++$order]);
                }
            }
            $record->delete();
            if ($locked->status === 'published') {
                app(CoursePublishing::class)->assertPublishable($locked);
            }
        });

        return true;
    }

    public function updateCourse(Course $course, array $data): Course
    {
        Gate::authorize('update', $course);

        return app(CourseFiles::class)->withUploads($course, function (callable $store) use ($course, $data): Course {
            $record = Course::lockForUpdate()->findOrFail($course->id);
            unset($data['school_id'],$data['status'],$data['requires_commercial_review']);
            if (($data['cover_path'] ?? null) instanceof UploadedFile) {
                $data['cover_path'] = $store($data['cover_path'], 'covers');
            }
            $record->fill($data);
            $record->save();
            if ($record->status === 'published') {
                app(CoursePublishing::class)->assertPublishable($record);
            }

            return $record;
        });
    }

    public function markPlan(Course $course, Plan $plan, string $field): void
    {
        Gate::authorize('update', $course);
        abort_unless(in_array($field, ['bar_plan_id', 'recommended_plan_id'], true) && $plan->course_id === $course->id && $plan->status === 'active', 422);
        DB::transaction(function () use ($course, $plan, $field): void {
            $record = Course::lockForUpdate()->findOrFail($course->id);
            $record->update([$field => (int) $record->$field === (int) $plan->id ? null : $plan->id]);
        });
    }
}
