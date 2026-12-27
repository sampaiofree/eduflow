<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Content;
use App\Models\Course;
use App\Models\CourseRecord;
use App\Models\Module;
use App\Models\Plan;
use App\Models\SchoolStorageSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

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
            if ($origin = $record->licensedCopy()) {
                if (app(LicenseImport::class)->tooFree($record->access_level, $origin->free_ceiling)) {
                    throw ValidationException::withMessages(['access_level' => 'O produtor não autorizou este nível de acesso.']);
                }
                if ($record->isDirty(['video_url', 'pdf_path', 'external_material_url', 'material_format', 'type'])) {
                    throw ValidationException::withMessages(['file' => 'O material licenciado só pode ser atualizado pela licença.']);
                }
            }
            $rules += ['status' => 'required|in:draft,published', 'access_level' => 'required|in:public,registered,paid', 'description' => 'nullable|string|max:10000'];
            if ($record->module_id && ! $course->modules()->whereKey($record->module_id)->where('type', $record->type)->exists()) {
                throw ValidationException::withMessages(['module_id' => 'Selecione um módulo deste curso e tipo de conteúdo.']);
            }
            if ($record->type === 'pdf') {
                $record->video_url = null;
                $record->material_format = $record->material_format ?? ($record->is_free ? 'images' : null);
                $rules['material_format'] = $record->is_free ? 'required|in:images,external' : 'nullable|in:images,external';
                if ($record->material_format === 'external') {
                    $record->pdf_path = null;
                    $rules['external_material_url'] = ['required', 'url:https', 'max:2048', 'not_regex:/^https:\/\/[^\/?#]*@|[\x00-\x20\\\\]/i'];
                } else {
                    $record->external_material_url = null;
                }
            } else {
                $record->pdf_path = null;
                $record->material_format = null;
            }
            if ($record->material_format === 'images') {
                $record->pdf_path = $record->exists ? $record->getOriginal('pdf_path') : null;
                $pages = $record->exists ? $record->pages()->get() : collect();
                if ($pages->isEmpty() && $record->status === 'published' && $record->is_free) {
                    throw ValidationException::withMessages(['pages' => 'Adicione pelo menos uma imagem válida para publicar a apostila.']);
                }
                if ($validateStoredMedia || ($record->isDirty('status') && $record->status === 'published')) {
                    foreach ($pages as $page) {
                        app(CourseFiles::class)->validatePath($page->image_path, $course, 'material-page');
                    }
                }
            } elseif ($record->exists && $record->getOriginal('material_format') === 'images' && $record->pages()->exists()) {
                throw ValidationException::withMessages(['pages' => 'Remova as páginas visuais ao trocar o formato ou o nível de acesso.']);
            }
            if ($record->pdf_path && ($validateStoredMedia || $record->isDirty('pdf_path') || ($record->isDirty('status') && $record->status === 'published'))) {
                app(CourseFiles::class)->validatePath($record->pdf_path, $course, 'pdf');
            }
            if ($record->is_free && $record->status === 'published' && (($record->material_format === 'pdf' && ! $record->pdf_path) || ($record->type === 'video' && ! app(VideoUrl::class)->embed($record->video_url)))) {
                throw ValidationException::withMessages(['status' => 'Conteúdo gratuito publicado exige PDF ou URL de vídeo válida.']);
            }
            if ($record->video_url && ! app(VideoUrl::class)->embed($record->video_url)) {
                throw ValidationException::withMessages(['video_url' => 'Use uma URL HTTPS válida do YouTube ou Vimeo.']);
            }
            if ($record->exists && $record->isDirty(['pdf_path', 'external_material_url', 'material_format'])) {
                $record->file_version = (int) $record->getOriginal('file_version') + 1;
            }
        }
        if ($record instanceof Certificate) {
            $rules += ['title' => 'required|string|max:255', 'hours' => 'required|integer|min:1|max:100000', 'template_mode' => 'required|in:custom,school_default', 'curriculum_text' => 'nullable|string|max:60000', 'status' => 'required|in:draft,published', 'description' => 'nullable|string|max:10000', 'requirements' => 'nullable|string|max:10000'];
            $this->validateCertificateImages($record, $course, $validateStoredMedia);
        }
        if ($record instanceof Plan) {
            if ($record->checkout_mode === 'manual') {
                if (! $course->isLicensed()) {
                    throw ValidationException::withMessages(['checkout_mode' => 'A matrícula manual sem checkout é exclusiva de cursos licenciados.']);
                }
                $record->checkout_url = null;
                $record->upsell_enabled = false;
                $record->upsell_plan_id = null;
            }
            $rules['checkout_mode'] = 'required|in:external,manual';
            if ($record->upsell_enabled && ($record->isDirty(['upsell_enabled', 'upsell_plan_id']) || ! $record->exists)) {
                $target = Plan::where('school_id', $record->school_id)->where('course_id', $record->course_id)->find($record->upsell_plan_id);
                if (! $target || $target->id === $record->id || $target->status !== 'active' || $target->price_cents <= $record->price_cents || ! filter_var($target->checkout_url, FILTER_VALIDATE_URL) || parse_url($target->checkout_url, PHP_URL_SCHEME) !== 'https') {
                    throw ValidationException::withMessages(['upsell_plan_id' => 'Selecione outro plano ativo deste curso, com preço superior e checkout HTTPS válido.']);
                }
            }
            $rules += ['name' => 'required|string|max:255', 'subtitle' => 'nullable|string|max:255', 'price_cents' => 'required|integer|min:1|max:999999999', 'benefits' => 'nullable|array|max:50', 'benefits.*' => 'required|string|max:500', 'status' => 'required|in:active,inactive', 'button_text' => 'required|string|max:100', 'highlight_text' => 'required|string|max:100', 'delivery_info' => 'nullable|string|max:10000', 'checkout_url' => ['nullable', 'url:https', 'max:2048']];
            if ($record->status === 'active' && $record->checkout_mode === 'external' && blank($record->checkout_url)) {
                throw ValidationException::withMessages(['checkout_url' => 'Informe o checkout HTTPS para ativar o plano.']);
            }
            if ($record->status === 'active' && ! $record->delivery_info) {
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
            'model_images.*' => ['required', 'array:path,label,thumbnail'],
            'model_images.*.thumbnail' => ['sometimes', 'string', 'max:255'],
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
                if (isset($image['thumbnail']) && $image['thumbnail'] !== $image['path']) {
                    $files->validatePath($image['thumbnail'], $course, 'image');
                }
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

        return app(CourseFiles::class)->withUploads($course, function (callable $store, callable $optimize, callable $storeCertificateTemplate) use ($course, $class, $data, $record): CourseRecord {
            $locked = Course::lockForUpdate()->findOrFail($course->id);
            Gate::authorize('update', $locked);
            $composition = app(LicensedCourseComposition::class);
            $acquired = $composition->acquiredContent($locked);
            if ($record) {
                abort_unless($record instanceof $class && (int) $record->course_id === (int) $locked->id && (int) $record->school_id === (int) $locked->school_id, 404);
                $record = $record->fresh() ?? abort(404);
            }
            $certificateIds = $data['certificate_ids'] ?? null;
            $planIds = $data['plan_ids'] ?? null;
            $material = array_intersect_key($data, array_flip(['material_pages', 'material_edition', 'material_revision', 'confirm_format_change']));
            $data = array_diff_key($data, $material);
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
                if ($record instanceof Certificate && ! array_key_exists('template_mode', $data)) {
                    $resolver = app(CertificateTemplateResolver::class);
                    $data['template_mode'] = $resolver->ready($resolver->school($locked->school)) ? 'school_default' : 'custom';
                }
            }
            if ($record instanceof Content && ($data['pdf_path'] ?? null) instanceof UploadedFile) {
                throw ValidationException::withMessages(['pdf_path' => 'Envie as páginas como imagens.']);
            }
            if ($record instanceof Certificate && isset($data['model_images'])) {
                Validator::make($data, [
                    'model_images' => ['array', 'list', 'max:'.Certificate::MAX_MODEL_IMAGES],
                    'model_images.*' => ['array:path,label'],
                    'model_images.*.label' => ['nullable', 'string', 'max:'.Certificate::MAX_IMAGE_LABEL_LENGTH],
                ])->validate();
                $existing = array_column($record->modelImages(), null, 'path');
                foreach ($data['model_images'] as &$image) {
                    unset($image['thumbnail']);
                    if (($image['path'] ?? null) instanceof UploadedFile) {
                        $optimized = $optimize($image['path'], 'certificates');
                        $image['path'] = $optimized['path'];
                        $image['thumbnail'] = $optimized['thumbnail'];
                    } elseif (is_string($image['path'] ?? null) && isset($existing[$image['path']]['thumbnail'])) {
                        $image['thumbnail'] = $existing[$image['path']]['thumbnail'];
                    }
                }
                unset($image);
            }

            if ($record instanceof Certificate) {
                $this->saveIssuanceSettings($locked, $record, $data, $storeCertificateTemplate);
            }
            if ($record instanceof Content) {
                $this->saveContent($locked, $record, $data, $material);
            } else {
                $record->fill($data);
                if ($record instanceof Certificate && $record->partner_review !== null) {
                    $revision = $record->reviewRevision();
                    if ($record->partner_review !== $revision) {
                        $record->partner_review = 'pending';
                        if ($record->issue_enabled) {
                            $preview = session('partner_preview.'.$record->id, []);
                            $template = app(CertificateTemplateResolver::class)->resolve($record);
                            if (! ($data['confirm_review'] ?? false) || ($preview['front'] ?? null) !== $revision || ($template->template_back_path && ($preview['back'] ?? null) !== $revision)) {
                                throw ValidationException::withMessages(['issue_enabled' => 'Salve a versão com emissão desabilitada, abra a prévia e confirme a revisão.']);
                            }
                            $record->partner_review = $revision;
                        }
                    }
                }
                $record->save();
            }
            if ($record instanceof Plan && $certificateIds !== null) {
                $this->sync($locked, $record, 'certificates', Certificate::class, $certificateIds);
            }
            if ($record instanceof Content && ($planIds !== null || $record->access_level !== 'paid')) {
                Validator::make(['plan_ids' => $planIds ?? []], ['plan_ids' => 'array|list', 'plan_ids.*' => 'integer'])->validate();
                $this->sync($locked, $record, 'plans', Plan::class, $record->access_level === 'paid' ? ($planIds ?? []) : []);
            }
            if ($record instanceof Certificate && $planIds !== null) {
                $this->sync($locked, $record, 'plans', Plan::class, $planIds);
            }
            if ($record instanceof Certificate && $record->status === 'published'
                && ($record->wasRecentlyCreated || $record->wasChanged('status') || $planIds !== null)
                && ! $record->plans()->where('status', 'active')->exists()
                && ! app(CertificateIssuer::class)->hasAcquiredRight($locked, $record)) {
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
            $composition->assertAcquiredContent($locked, $acquired);
            if ($record instanceof Content && $record->status === 'published' && ($record->wasRecentlyCreated || $record->wasChanged(['video_url', 'file_version', 'status', 'title', 'description']))) {
                app(PartnerRevisions::class)->schedule($record);
            }
            Log::info('Registro do curso salvo', ['school_id' => $locked->school_id, 'course_id' => $locked->id, 'record_type' => $class, 'record_id' => $record->id, 'changed_fields' => array_keys($record->getChanges()), 'user_id' => auth()->id()]);

            return $record;
        });
    }

    /**
     * @param  list<int|string>  $contentIds
     * @param  list<int|string>  $planIds
     * @return array{updated: int, skipped: int, without_plans: int}
     */
    public function updateContentPlans(Course $course, array $contentIds, array $planIds, bool $detach = false): array
    {
        Gate::authorize('update', $course);
        Validator::make(['content_ids' => $contentIds, 'plan_ids' => $planIds], [
            'content_ids' => 'required|array|list|min:1',
            'content_ids.*' => 'required|integer|min:1',
            'plan_ids' => 'required|array|list|min:1',
            'plan_ids.*' => 'required|integer|min:1',
        ])->validate();
        $contentIds = array_values(array_unique($contentIds));
        $planIds = array_values(array_unique($planIds));

        return DB::transaction(function () use ($course, $contentIds, $planIds, $detach): array {
            $locked = Course::lockForUpdate()->findOrFail($course->id);
            Gate::authorize('update', $locked);
            $composition = app(LicensedCourseComposition::class);
            $acquired = $composition->acquiredContent($locked);
            $contents = $locked->contents()->where('school_id', $locked->school_id)->whereKey($contentIds)->lockForUpdate()->get();
            if ($contents->count() !== count($contentIds)) {
                throw ValidationException::withMessages(['content_ids' => 'Selecione somente conteúdos deste curso.']);
            }
            if ($locked->plans()->where('school_id', $locked->school_id)->whereKey($planIds)->count() !== count($planIds)) {
                throw ValidationException::withMessages(['plan_ids' => 'Selecione somente planos deste curso.']);
            }

            $result = ['updated' => 0, 'skipped' => 0, 'without_plans' => 0];
            $links = array_fill_keys($planIds, ['school_id' => $locked->school_id, 'course_id' => $locked->id]);
            foreach ($contents as $content) {
                if ($content->access_level !== 'paid') {
                    $result['skipped']++;

                    continue;
                }
                $this->validateRecord($content);
                if ($detach) {
                    $changed = $content->plans()->detach($planIds) > 0;
                    if ($changed && ! $content->plans()->exists()) {
                        $result['without_plans']++;
                    }
                } else {
                    $changes = $content->plans()->syncWithoutDetaching($links);
                    $changed = $changes['attached'] !== [];
                }
                if ($changed) {
                    $result['updated']++;
                }
            }
            if ($locked->status === 'published') {
                app(CoursePublishing::class)->assertPublishable($locked);
            }
            $composition->assertAcquiredContent($locked, $acquired);
            Log::info('Vínculos de conteúdos com planos atualizados', [
                'school_id' => $locked->school_id, 'course_id' => $locked->id,
                'content_ids' => $contentIds, 'plan_ids' => $planIds,
                'operation' => $detach ? 'detach' : 'attach', 'result' => $result, 'user_id' => auth()->id(),
            ]);

            return $result;
        });
    }

    private function saveIssuanceSettings(Course $course, Certificate $record, array $data, callable $store): void
    {
        $data = array_intersect_key($data, array_flip(['issue_enabled', 'template_mode', 'curriculum_text', 'template_front_path', 'template_back_path', 'layout_map']));
        if ($data === []) {
            return;
        }
        Validator::make($data, ['issue_enabled' => 'sometimes|boolean', 'layout_map' => 'nullable|array', 'template_mode' => 'sometimes|in:custom,school_default', 'curriculum_text' => 'nullable|string|max:60000'])->validate();
        $record->template_mode = $data['template_mode'] ?? $record->template_mode;
        $record->issue_enabled = $data['issue_enabled'] ?? $record->issue_enabled;
        if ($record->template_mode === 'school_default') {
            if ($record->partner_review && ! $record->issue_enabled) {
                return;
            }
            $template = app(CertificateTemplateResolver::class)->resolve($record);
            app(CertificateTemplateResolver::class)->validate($template);
            if ($record->issue_enabled) {
                app(CertificateRenderer::class)->validateConfiguration($course, $template);
            }

            return;
        }
        if (array_key_exists('curriculum_text', $data)) {
            $record->curriculum_text = $data['curriculum_text'];
        }
        $map = array_key_exists('layout_map', $data) ? $data['layout_map'] : $record->layout_map;
        $enabled = $data['issue_enabled'] ?? $record->issue_enabled;
        foreach (['front', 'back'] as $side) {
            $key = 'template_'.$side.'_path';
            if (! array_key_exists($key, $data) || $data[$key] === $record->$key) {
                continue;
            }
            if ($data[$key] !== null && ! $data[$key] instanceof UploadedFile) {
                throw ValidationException::withMessages([$key => 'Envie um arquivo para substituir a arte.']);
            }

            $record->$key = $data[$key] === null ? null : $store($course, $data[$key]);
            $enabled = false;
            if ($map !== null) {
                $map = array_filter($map, fn (mixed $box): bool => ! is_array($box) || ($box['page'] ?? null) !== $side);
            }
        }

        $renderer = app(CertificateRenderer::class);
        $record->forceFill(['issue_enabled' => $enabled, 'layout_map' => $map]);
        $renderer->validateMap($map, (bool) $record->template_back_path, (bool) $enabled);
        if ($enabled) {
            $renderer->validateConfiguration($course, $record);
        }
    }

    public function duplicate(Course $course, Plan|Certificate $source, string $name): Plan|Certificate
    {
        Gate::authorize('update', $course);
        $field = $source instanceof Plan ? 'name' : 'title';
        $name = trim($name);
        Validator::make([$field => $name], [$field => 'required|string|max:255'])->validate();
        $created = [];
        $settings = null;
        $storage = app(SchoolStorage::class);
        $files = app(CourseFiles::class);

        try {
            return $storage->serialized($course->school_id, function () use ($course, $source, $name, $field, $storage, $files, &$settings, &$created): Plan|Certificate {
                $locked = Course::lockForUpdate()->findOrFail($course->id);
                $source = $source::where('course_id', $locked->id)->where('school_id', $locked->school_id)->lockForUpdate()->findOrFail($source->id);
                $copy = $source->replicate(['sort_order'])->unsetRelations();
                $copy->$field = $name;
                $copy->status = $source instanceof Plan ? 'inactive' : 'draft';
                if ($copy instanceof Plan) {
                    $copy->upsell_enabled = false;
                }
                $copy->sort_order = (int) $source::where('course_id', $locked->id)->where('school_id', $locked->school_id)->max('sort_order') + 1;

                if ($source instanceof Certificate) {
                    $copyFile = function (string $path) use ($locked, $storage, $files, &$settings, &$created): string {
                        $files->validatePath($path, $locked, 'image');
                        $settings ??= $storage->requireBrand($locked->school_id);
                        $disk = $storage->disk($settings);
                        $new = $files->prefix($locked).'certificates/'.Str::uuid().'.'.pathinfo($path, PATHINFO_EXTENSION);
                        $created[] = $new;
                        if (! $storage->perform(fn () => $disk->copy($path, $new))) {
                            throw new MediaUnavailable;
                        }

                        if ($settings->school_id !== $locked->school_id) {
                            $storage->track($settings, $new, $storage->metadata($settings, $new)['size']);
                        }

                        return $new;
                    };
                    $copy->model_images = array_map(function (array $image) use ($copyFile): array {
                        $primary = $copyFile($image['path']);
                        if (isset($image['thumbnail'])) {
                            $image['thumbnail'] = $image['thumbnail'] === $image['path'] ? $primary : $copyFile($image['thumbnail']);
                        }
                        $image['path'] = $primary;

                        return $image;
                    }, $source->modelImages());
                    $copy->issue_enabled = false;
                    if ($copy->partner_review !== null) {
                        $copy->partner_review = 'pending';
                    }
                    foreach (['template_front_path', 'template_back_path'] as $field) {
                        if (! $source->$field) {
                            continue;
                        }
                        $settings ??= $storage->requireBrand($locked->school_id);
                        $media = app(CertificateMedia::class);
                        $bytes = $media->read($locked, $source->$field, 'templates', $settings);
                        $path = $media->path($locked, 'templates');
                        $created[] = $path;
                        $media->write($settings, $path, $bytes);
                        $copy->$field = $path;
                    }
                }

                $copy->save();
                if ($source instanceof Plan) {
                    $this->sync($locked, $copy, 'certificates', Certificate::class, $source->certificates()->pluck('certificates.id')->all());
                } else {
                    $this->sync($locked, $copy, 'plans', Plan::class, $source->plans()->pluck('plans.id')->all());
                }
                if ($locked->status === 'published') {
                    app(CoursePublishing::class)->assertPublishable($locked);
                }
                Log::info('Registro do curso duplicado', ['school_id' => $locked->school_id, 'course_id' => $locked->id, 'record_type' => $source::class, 'source_id' => $source->id, 'record_id' => $copy->id, 'user_id' => auth()->id()]);

                return $copy;
            });
        } catch (Throwable $exception) {
            if ($settings instanceof SchoolStorageSetting && $created !== []) {
                try {
                    $storage->deleteUncommitted($settings->school_id, $settings->version, $created);
                } catch (Throwable) {
                    Log::warning('Falha ao limpar arquivos de uma cópia incompleta', ['school_id' => $course->school_id]);
                }
            }
            if ($exception instanceof MediaUnavailable) {
                throw ValidationException::withMessages(['file' => MediaUnavailable::MESSAGE]);
            }

            throw $exception;
        }
    }

    private function saveContent(Course $course, Content $content, array $data, array $material): void
    {
        if ($content->isLicensed() && (array_key_exists('material_pages', $material) || array_key_exists('pdf_path', $data) || array_key_exists('video_url', $data))) {
            throw ValidationException::withMessages(['file' => 'O material licenciado só pode ser atualizado pela licença.']);
        }
        $originalId = $content->id;
        $originalFormat = $content->material_format;
        if ($originalId !== null && array_key_exists('material_revision', $material) && $material['material_revision'] !== $content->file_version) {
            throw ValidationException::withMessages(['pages' => 'Esta apostila foi alterada. Reabra a edição para continuar.']);
        }

        $content->fill($data);
        $format = $content->type === 'pdf' ? ($content->material_format ?? ($content->is_free ? 'pdf' : null)) : null;
        $changesFormat = $originalFormat !== null && $format !== null && $format !== $originalFormat;
        if ($changesFormat && empty($material['confirm_format_change'])) {
            throw ValidationException::withMessages(['confirmFormatChange' => 'Confirme a substituição do material atual.']);
        }

        if ($format === 'images' && array_key_exists('material_pages', $material)) {
            if ($originalId === null) {
                $status = $content->status;
                $content->status = 'draft';
                $content->save();
                $content->status = $status;
            }
            $changed = app(MaterialPages::class)->saveOrder($course, $content, $material['material_pages'], $material['material_edition'] ?? '', $originalId);
            if ($changed && $originalId !== null) {
                $content->file_version++;
            }
        } elseif ($originalFormat === 'images' && $format !== 'images') {
            $content->pages()->delete();
        }

        if ($changesFormat && $format !== 'external' && ($format === 'images' ? ! $content->pages()->exists() : ! $content->pdf_path)) {
            throw ValidationException::withMessages(['pages' => 'Envie o material válido no novo formato antes de confirmar a troca.']);
        }
        $content->save();
    }

    private function sync(Course $course, CourseRecord $record, string $relation, string $class, array $ids): void
    {
        $ids = array_values(array_unique($ids));
        if ($class::where('course_id', $course->id)->where('school_id', $course->school_id)->whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages([$relation => 'Selecione somente registros deste curso.']);
        }
        $record->$relation()->sync(array_fill_keys($ids, ['school_id' => $course->school_id, 'course_id' => $course->id]));
    }

    public function deleteModules(Course $course, string $type): int
    {
        Gate::authorize('update', $course);
        Validator::make(['type' => $type], ['type' => 'required|in:pdf,video'])->validate();

        return app(SchoolStorage::class)->serialized($course->school_id, function () use ($course, $type): int {
            $locked = Course::lockForUpdate()->findOrFail($course->id);
            Gate::authorize('update', $locked);
            $modules = $locked->modules()->where('school_id', $locked->school_id)->where('type', $type)->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get();
            foreach ($modules as $module) {
                $this->delete($locked, $module);
            }
            Log::info('Módulos do curso excluídos', ['school_id' => $locked->school_id, 'course_id' => $locked->id, 'type' => $type, 'module_ids' => $modules->modelKeys(), 'user_id' => auth()->id()]);

            return $modules->count();
        });
    }

    public function delete(Course $course, CourseRecord $record): bool
    {
        Gate::authorize('update', $course);
        abort_unless((int) $record->course_id === (int) $course->id && (int) $record->school_id === (int) $course->school_id, 404);
        app(SchoolStorage::class)->serialized($course->school_id, function () use ($course, $record): void {
            $locked = Course::lockForUpdate()->findOrFail($course->id);
            Gate::authorize('update', $locked);
            $composition = app(LicensedCourseComposition::class);
            $acquired = $composition->acquiredContent($locked);
            if ($record instanceof Module) {
                $order = (int) $locked->contents()->where('type', $record->type)->whereNull('module_id')->max('sort_order');
                foreach ($record->contents()->orderBy('sort_order')->orderBy('id')->get() as $item) {
                    $item->update(['module_id' => null, 'sort_order' => ++$order]);
                }
            }
            if ($record instanceof Certificate) {
                if ($record->issuedCertificates()->finalized()->exists()) {
                    throw ValidationException::withMessages(['certificate' => 'Este certificado possui emissões registradas. Arquive sua publicação para manter o histórico.']);
                }
                $record->issuedCertificates()->where('status', 'draft')->delete();
            }
            if ($record instanceof Plan && $record->paymentOfferMappings()->exists()) {
                throw ValidationException::withMessages(['plan' => 'Remova os vínculos de ofertas antes de excluir este plano.']);
            }
            $record->delete();
            $composition->assertAcquiredContent($locked, $acquired);
            if ($locked->status === 'published') {
                app(CoursePublishing::class)->assertPublishable($locked);
            }
        });

        return true;
    }

    public function updateCourse(Course $course, array $data, bool $resetPlanTexts = false): Course
    {
        Gate::authorize('update', $course);

        $hasNewCover = ($data['cover_path'] ?? null) instanceof UploadedFile;

        return app(CourseFiles::class)->withUploads($course, function (callable $store, callable $optimize) use ($course, $data, $hasNewCover, $resetPlanTexts): Course {
            $record = Course::lockForUpdate()->findOrFail($course->id);
            unset($data['school_id'],$data['status'],$data['requires_commercial_review']);
            if ($hasNewCover) {
                $cover = $optimize($data['cover_path'], 'covers');
                $data['cover_path'] = $cover['path'];
                $data['cover_design'] = null;
                $record->cover_variants = $cover['cover_variants'];
            }
            if (is_array($data['presentation_testimonials'] ?? null)) {
                foreach ($data['presentation_testimonials'] as &$testimonial) {
                    $photo = $testimonial['photo'] ?? null;
                    if ($photo instanceof UploadedFile) {
                        $testimonial['photo'] = $record->school->partner_since ? $optimize($photo, 'testimonials')['path'] : $store($photo, 'testimonials');
                    } elseif (is_string($photo) && filled($photo)) {
                        app(CourseFiles::class)->validatePath($photo, $record, 'image');
                    }
                }
                unset($testimonial);
            }
            $record->fill($data);
            $record->save();
            if ($resetPlanTexts) {
                $record->plans()->where('school_id', $record->school_id)->update(Plan::RECOMMENDED_TEXTS);
            }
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
