<?php

namespace App\Services;

use App\Models\Content;
use App\Models\Course;
use App\Models\CourseRecord;
use App\Models\Module;
use App\Models\Plan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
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
                if ($validateStoredMedia && app(LicensedMaterialMedia::class)->shared($pages->first()?->image_path)) {
                    app(LicensedMaterialMedia::class)->validateSharedWorkbook($course, $record, $pages);
                } elseif ($validateStoredMedia || ($record->isDirty('status') && $record->status === 'published')) {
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
        if ($record instanceof Plan) {
            if ($record->checkout_mode === 'manual' && ! $course->isLicensed()) {
                throw ValidationException::withMessages(['checkout_mode' => 'A matrícula manual sem checkout é exclusiva de cursos licenciados.']);
            }
            if ($record->checkout_mode === 'pix') {
                if (! Plan::supportsPix($course->school)) {
                    throw ValidationException::withMessages(['checkout_mode' => 'O Pix manual é exclusivo de escolas parceiras ou licenciadas.']);
                }
                if (is_string($record->pix_code)) {
                    $record->pix_code = filled($record->pix_code) ? trim($record->pix_code) : null;
                }
                if (blank($record->delivery_info)) {
                    $record->delivery_info = 'Após a confirmação do pagamento, a escola enviará as instruções de acesso.';
                }
                $rules['pix_code'] = 'nullable|string|max:512';
            } else {
                $record->pix_code = null;
            }
            if ($record->checkout_mode !== 'external') {
                $record->checkout_url = null;
                $record->upsell_enabled = false;
                $record->upsell_plan_id = null;
                $record->suggested_upsell_id = null;
            }
            if (is_string($record->getAttributes()['certificate_hours'] ?? null) && blank($record->getAttributes()['certificate_hours'])) {
                $record->certificate_hours = null;
            }
            $rules['certificate_hours'] = 'nullable|integer|min:1|max:100000';
            $rules['checkout_mode'] = 'required|in:external,manual,pix';
            if ($record->upsell_enabled && ($record->isDirty(['upsell_enabled', 'upsell_plan_id']) || ! $record->exists)) {
                $target = Plan::where('school_id', $record->school_id)->where('course_id', $record->course_id)->where('checkout_mode', 'external')->find($record->upsell_plan_id);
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
        if ($record instanceof Plan && $record->checkout_mode === 'pix') {
            app(PixCheckout::class)->validatePlan((clone $record)->setRelation('school', $course->school));
        }
    }

    /** @param class-string<CourseRecord> $class */
    public function save(Course $course, string $class, array $data, ?CourseRecord $record = null): CourseRecord
    {
        Gate::authorize('update', $course);
        abort_unless(in_array($class, [Content::class, Module::class, Plan::class], true), 422);

        return app(CourseFiles::class)->withUploads($course, function () use ($course, $class, $data, $record): CourseRecord {
            $locked = Course::lockForUpdate()->findOrFail($course->id);
            Gate::authorize('update', $locked);
            $composition = app(LicensedCourseComposition::class);
            $acquired = $composition->acquiredContent($locked);
            if ($record) {
                abort_unless($record instanceof $class && (int) $record->course_id === (int) $locked->id && (int) $record->school_id === (int) $locked->school_id, 404);
                $record = $record->fresh() ?? abort(404);
            }
            $planIds = $data['plan_ids'] ?? null;
            $material = array_intersect_key($data, array_flip(['material_pages', 'material_edition', 'material_revision', 'confirm_format_change']));
            $data = array_diff_key($data, $material);
            unset($data['school_id'],$data['course_id'],$data['plan_ids'],$data['file_version']);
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
                throw ValidationException::withMessages(['pdf_path' => 'Envie as páginas como imagens.']);
            }
            if ($record instanceof Content) {
                $this->saveContent($locked, $record, $data, $material);
            } elseif ($record instanceof Plan) {
                $this->savePlan($locked, $record, $data);
            } else {
                $record->fill($data);
                $record->save();
            }
            if ($record instanceof Content && ($planIds !== null || $record->access_level !== 'paid')) {
                Validator::make(['plan_ids' => $planIds ?? []], ['plan_ids' => 'array|list', 'plan_ids.*' => 'integer'])->validate();
                $this->sync($locked, $record, 'plans', Plan::class, $record->access_level === 'paid' ? ($planIds ?? []) : []);
            }
            if ($record instanceof Plan && $record->wasChanged('checkout_mode') && $record->checkout_mode !== 'external') {
                $locked->plans()->where('upsell_plan_id', $record->id)->update(['upsell_enabled' => false, 'upsell_plan_id' => null]);
                $locked->plans()->where('suggested_upsell_id', $record->id)->update(['suggested_upsell_id' => null]);
            }
            if ($locked->status === 'published') {
                app(CoursePublishing::class)->assertPublishable($locked);
            }
            $composition->assertAcquiredContent($locked, $acquired);
            if ($record instanceof Content && $record->status === 'published' && ($record->wasRecentlyCreated || $record->wasChanged(['video_url', 'file_version', 'status', 'title', 'description', 'module_id', 'sort_order', 'material_format', 'access_level']))) {
                app(CatalogMaterials::class)->refreshItem($record);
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

    public function duplicate(Course $course, Plan $source, string $name): Plan
    {
        Gate::authorize('update', $course);
        $name = trim($name);
        Validator::make(['name' => $name], ['name' => 'required|string|max:255'])->validate();

        return app(SchoolStorage::class)->serialized($course->school_id, function () use ($course, $source, $name): Plan {
            $locked = Course::lockForUpdate()->findOrFail($course->id);
            $source = $locked->plans()->where('school_id', $locked->school_id)->lockForUpdate()->findOrFail($source->id);
            $copy = $source->replicate(['sort_order', 'pix_code'])->unsetRelations();
            $copy->name = $name;
            $copy->status = 'inactive';
            $copy->upsell_enabled = false;
            $copy->sort_order = (int) $locked->plans()->max('sort_order') + 1;
            $copy->save();
            if ($locked->status === 'published') {
                app(CoursePublishing::class)->assertPublishable($locked);
            }
            Log::info('Registro do curso duplicado', ['school_id' => $locked->school_id, 'course_id' => $locked->id, 'record_type' => Plan::class, 'source_id' => $source->id, 'record_id' => $copy->id, 'user_id' => auth()->id()]);

            return $copy;
        });
    }

    private function savePlan(Course $course, Plan $plan, array $data): void
    {
        $selections = [
            'recommended_plan_id' => Arr::pull($data, 'is_recommended'),
            'bar_plan_id' => Arr::pull($data, 'use_in_bar'),
        ];
        $plan->fill($data);
        $plan->save();

        foreach ($selections as $field => $selected) {
            if ($plan->status === 'active' && $selected === null) {
                continue;
            }
            if ($plan->status === 'active' && $selected) {
                $course->$field = $plan->id;
            } elseif ((int) $course->$field === (int) $plan->id) {
                $course->$field = null;
            }
        }
        if ($course->isDirty()) {
            $course->save();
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
                Validator::make($data, [
                    'presentation_testimonials.*' => 'array:name,text,authorized,original_index',
                    'presentation_testimonials.*.original_index' => 'nullable|integer|min:0|max:19|distinct',
                ])->validate();
                $existing = $record->presentation_testimonials ?? [];
                foreach ($data['presentation_testimonials'] as $index => $testimonial) {
                    $original = $existing[$testimonial['original_index'] ?? -1] ?? [];
                    unset($testimonial['original_index']);
                    $data['presentation_testimonials'][$index] = $testimonial + Arr::only($original, ['photo', 'rating']);
                }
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
