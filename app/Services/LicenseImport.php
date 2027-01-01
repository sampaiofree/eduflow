<?php

namespace App\Services;

use App\Jobs\CopyLicensedCourse;
use App\Models\Content;
use App\Models\Course;
use App\Models\CourseLicense;
use App\Models\LicensingOffer;
use App\Models\Module;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class LicenseImport
{
    public function __construct(private LicensingOfferWriter $offers, private LicensingSettings $settings, private LicenseBalance $balance, private SchoolStorage $storage, private LicensedMaterialMedia $media) {}

    public function prepare(SchoolLicense $license, string $commandId, ?int $targetId = null, ?array $itemIds = null, bool $confirm = false, bool $update = false, bool $template = false, ?int $revision = null): int
    {
        Gate::authorize('view', $license);
        $actor = auth()->user();
        if (! preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $commandId)) {
            throw ValidationException::withMessages(['command_id' => 'Identificador de importação inválido.']);
        }
        $fingerprint = hash('sha256', json_encode([$license->id, $targetId, $itemIds, $confirm, $update, ...($template || $revision !== null ? [$template, $revision] : [])], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($license, $commandId, $targetId, $itemIds, $confirm, $update, $actor, $fingerprint, $template, $revision): int {
            $this->lockSchools($license);
            $previous = DB::table('licensing_imports')->where('licensee_school_id', $license->licensee_school_id)->where('command_id', $commandId)->lockForUpdate()->first();
            $fromCatalog = $revision !== null && $commandId === 'catalog-'.$license->offer_id;
            $rebuild = $previous && $previous->state === 'failed' && $fromCatalog;
            if ($previous && ! $rebuild) {
                abort_unless(hash_equals($this->manifest($previous)['fingerprint'], $fingerprint), 409, 'Comando já utilizado com outra seleção.');

                return $previous->id;
            }
            $current = SchoolLicense::lockForUpdate()->findOrFail($license->id);
            Gate::authorize('view', $current);
            $this->assertAvailable($current);
            if ($template && (! $current->licensee->partner_since || ! $current->offer->commercial_template || $revision !== $current->offer->revision || $targetId !== null || $itemIds !== null)) {
                throw ValidationException::withMessages(['template' => 'Revise o modelo antes de importar.']);
            }
            $selected = $this->offers->items($current->offer);
            if ($itemIds !== null) {
                $selected = $selected->whereIn('id', $itemIds);
                if ($selected->count() !== count(array_unique($itemIds))) {
                    throw ValidationException::withMessages(['items' => 'Selecione apenas conteúdos autorizados.']);
                }
            }
            if ($selected->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Escolha pelo menos um conteúdo.']);
            }
            if ($current->licensee->partner_since) {
                app(CatalogEditions::class)->assertAvailable($current->offer, $selected->pluck('id')->all());
            }
            $new = $targetId === null;
            $target = $new ? new Course(Course::RECOMMENDED_SALES_TEXTS) : Course::where('school_id', $current->licensee_school_id)->where('licensing_import_pending', false)->lockForUpdate()->findOrFail($targetId);
            if ($rebuild) {
                $target = Course::where('school_id', $current->licensee_school_id)->where('licensing_import_pending', true)->lockForUpdate()->findOrFail($previous->course_id);
            } elseif ($new) {
                $target->forceFill(['school_id' => $current->licensee_school_id, 'title' => $current->offer->sourceCourse->title, 'description' => $current->licensee->partner_since ? null : $current->offer->sourceCourse->description, 'slug' => Str::limit($current->offer->sourceCourse->slug, 115, '').'-'.Str::lower((string) Str::ulid()), 'status' => 'draft', 'licensing_import_pending' => true])->save();
            }
            $links = $this->assertDestination($target, $current, $confirm || $new);
            $selection = $selected->map(fn ($item): array => ['id' => $item->id, 'content_id' => $item->content_id, 'source_key' => $item->source_key, 'revision' => $item->revision, 'free_ceiling' => $item->free_ceiling])->values()->all();
            $manifest = ['fingerprint' => $fingerprint, 'items' => $selection, 'links' => $links, 'new' => $new, 'update' => $update, 'template' => $template, 'revision' => $revision];
            $attributes = ['licensee_school_id' => $current->licensee_school_id, 'course_id' => $target->id, 'school_license_id' => $current->id, 'actor_id' => $actor->id, 'command_id' => $commandId, 'manifest' => Crypt::encryptString(json_encode($manifest, JSON_THROW_ON_ERROR)), 'state' => 'pending', 'created_at' => now(), 'updated_at' => now()];
            if ($rebuild) {
                $id = $previous->id;
                DB::table('licensing_imports')->where('id', $id)->update($attributes);
            } else {
                $id = DB::table('licensing_imports')->insertGetId($attributes);
            }
            if ($fromCatalog && app()->environment('local') && config('queue.default') === 'database') {
                DB::afterCommit(static function () use ($id): void {
                    CopyLicensedCourse::dispatch($id)->onConnection('deferred');
                });
            } else {
                CopyLicensedCourse::dispatch($id)->afterCommit();
            }

            return $id;
        }, 3);
    }

    public function retry(int $id): void
    {
        $school = app(LicensingContext::class)->school();
        $import = DB::table('licensing_imports')->where('licensee_school_id', $school->id)->find($id);
        abort_unless($import && $import->state !== 'complete', 404);
        Gate::authorize('view', SchoolLicense::findOrFail($import->school_license_id));
        CopyLicensedCourse::dispatch($import->id);
    }

    private function manifest(object $import): array
    {
        return json_decode(Crypt::decryptString($import->manifest), true, flags: JSON_THROW_ON_ERROR);
    }

    private function lockSchools(SchoolLicense $license): void
    {
        School::whereIn('id', [$license->producer_school_id, $license->licensee_school_id])->orderBy('id')->lockForUpdate()->get();
    }

    public function assertAvailable(SchoolLicense $license): void
    {
        if ($license->licensee->partner_since && (app(SchoolWallet::class)->blocked(collect([$license]), true) || app(SchoolWallet::class)->balance($license->licensee_school_id) < 0 || $license->offer->sourceCourse->status === 'archived')) {
            throw ValidationException::withMessages(['license' => 'Importação indisponível. Confira a autorização e o saldo da escola.']);
        }
        if (! $this->settings->allowsImports($license->producer) || ! app(SchoolCapabilities::class)->importLicensed($license->licensee) || $license->state !== 'active' || $this->balance->debt($license) > 0) {
            throw ValidationException::withMessages(['license' => 'A licença está indisponível para importação.']);
        }
    }

    private function assertDestination(Course $target, SchoolLicense $license, bool $confirm): array
    {
        abort_unless($target->school_id === $license->licensee_school_id, 403);
        if (app(SchoolCapabilities::class)->exclusive() && ! $target->licensing_import_pending && ! app(LicensedCourseComposition::class)->hasOfficialOrigins($target)) {
            throw ValidationException::withMessages(['course' => 'Escolha um curso licenciado da própria escola.']);
        }
        if (LicensingOffer::where('source_course_id', $target->id)->exists()) {
            throw ValidationException::withMessages(['course' => 'Um produto de origem de licenças não pode receber conteúdos licenciados.']);
        }
        $links = $target->courseLicenses()->orderBy('school_license_id')->pluck('school_license_id')->map(fn ($id): int => (int) $id)->all();
        if (! in_array($license->id, $links, true)) {
            if ($target->first_enrolled_at || DB::table('enrollments')->where('course_id', $target->id)->exists()) {
                throw ValidationException::withMessages(['course' => 'O curso já possui histórico de matrícula e não pode receber outra licença.']);
            }
            if (! $confirm) {
                throw ValidationException::withMessages(['course' => 'Confirme o vínculo permanente e o custo por matrícula.']);
            }
        }

        return $links;
    }

    public function run(int $id): void
    {
        $lock = Cache::lock('license-import:'.$id, 1800);
        if (! $lock->get()) {
            return;
        }
        $paths = [];
        $destinationStorage = null;
        $applyingTemplate = false;
        try {
            $import = DB::table('licensing_imports')->find($id);
            if (! $import || $import->state === 'complete') {
                return;
            }
            $manifest = $this->manifest($import);
            if (isset($manifest['previous'])) {
                DB::table('licensing_imports')->where('id', $id)->whereIn('state', ['pending', 'copying'])
                    ->update(['state' => 'failed', 'failure_code' => 'propagation_paused', 'updated_at' => now()]);

                return;
            }
            $license = SchoolLicense::with(['producer', 'licensee', 'offer.sourceCourse'])->findOrFail($import->school_license_id);
            $target = Course::where('school_id', $license->licensee_school_id)->findOrFail($import->course_id);
            $actor = User::findOrFail($import->actor_id);
            abort_unless($actor->canManageSchool($target->school_id), 403);
            $this->assertAvailable($license);
            $source = $license->offer->sourceCourse;
            $shared = (bool) $license->licensee->partner_since;
            $contents = $source->contents()->whereIn('id', array_column($manifest['items'], 'content_id'))
                ->with($shared ? ['module'] : ['pages', 'module'])->get()->keyBy('id');
            $hasFiles = $contents->contains('type', 'pdf');
            $sourceStorage = $hasFiles ? $this->storage->settings($source->school_id) : null;
            $editions = $shared && $hasFiles ? app(CatalogEditions::class)->forImport($license->offer, array_column($manifest['items'], 'id')) : collect();
            $destinationStorage = $shared ? $sourceStorage : ($hasFiles ? $this->storage->settings($target->school_id) : null);
            if (($manifest['template'] ?? false) && ! empty($license->offer->commercial_template['cover'])) {
                $destinationStorage = $this->storage->requireBrand($target->school_id);
            }
            if ($hasFiles && (! $sourceStorage || ! $destinationStorage)) {
                DB::table('licensing_imports')->where('id', $id)->update(['state' => 'failed', 'failure_code' => 'storage_required', 'updated_at' => now()]);

                return;
            }
            DB::table('licensing_imports')->where('id', $id)->update(['state' => 'copying', 'failure_code' => null, 'source_storage_version' => $sourceStorage?->version, 'target_storage_version' => $destinationStorage?->version, 'updated_at' => now()]);
            $copied = [];
            $previous = DB::table('licensed_contents')->where('course_id', $target->id)
                ->whereIn('course_license_id', $target->courseLicenses()->where('school_license_id', $license->id)->select('id'))
                ->get()->keyBy('source_key');
            foreach ($manifest['items'] as $selection) {
                $content = $contents->get($selection['content_id']);
                if (! $content || $this->offers->revision($content, $selection['free_ceiling']) !== $selection['revision']) {
                    throw ValidationException::withMessages(['items' => 'A origem foi atualizada. Revise a seleção.']);
                }
                $edition = $editions->get($selection['id']);
                if ($shared && $content->type === 'pdf') {
                    if (! $edition) {
                        throw new MediaUnavailable;
                    }
                    $selection['revision'] = $edition['revision'];
                    $content->title = $edition['title'];
                    $content->description = $edition['description'];
                }
                $existing = $previous->get($selection['source_key']);
                if ($existing && ($existing->source_revision === $selection['revision'] || ! $manifest['update'])) {
                    continue;
                }
                $pages = [];
                if ($content->type === 'video' && ! app(VideoUrl::class)->embed($content->video_url)) {
                    throw ValidationException::withMessages(['items' => 'A aula não possui vídeo disponível.']);
                }
                if ($edition) {
                    foreach ($edition['pages'] as $position => $page) {
                        $pathsForPage = $this->media->sharedPaths($target, $selection, $page['hashes'], $position);
                        unset($page['hashes']);
                        $pages[] = $page + $pathsForPage + ['original_filename' => 'pagina-'.$page['sort_order'].'.webp'];
                    }
                } elseif ($content->type === 'pdf') {
                    if ($content->material_format !== 'images' || $content->pages->isEmpty()) {
                        throw ValidationException::withMessages(['items' => 'A apostila não possui páginas visuais disponíveis.']);
                    }
                    foreach ($content->pages as $page) {
                        $row = $page->only(['width', 'height', 'sort_order']);
                        $row['original_filename'] = 'pagina-'.$page->sort_order.'.webp';
                        foreach (['image_path', 'thumbnail_path', 'reading_path'] as $field) {
                            $path = $page->$field;
                            if ($path && ! isset($paths[$path])) {
                                $paths[$path] = $this->media->destination($target, $path, $id);
                                $this->media->copy($source, $target, $sourceStorage, $destinationStorage, $path, $id);
                            }
                            $row[$field] = $path ? $paths[$path] : null;
                        }
                        $pages[] = $row;
                    }
                }
                $copied[] = ['selection' => $selection, 'content' => $content, 'pages' => $pages, 'existing' => $existing];
            }
            $applyingTemplate = $manifest['template'] ?? false;
            DB::transaction(function () use ($id, $import, $manifest, $license, $target, $source, $actor, $sourceStorage, &$destinationStorage, $copied, $shared, &$paths): void {
                $this->lockSchools($license);
                $target = Course::lockForUpdate()->findOrFail($target->id);
                $license = SchoolLicense::lockForUpdate()->findOrFail($license->id);
                abort_unless($actor->fresh()->canManageSchool($target->school_id), 403);
                $this->assertAvailable($license);
                if ($this->assertDestination($target, $license, true) !== $manifest['links'] || ($sourceStorage && ($this->storage->settings($source->school_id)?->version !== $sourceStorage->version || (! $shared && $this->storage->settings($target->school_id)?->version !== $destinationStorage->version)))) {
                    throw ValidationException::withMessages(['import' => 'A configuração ou o custo mudou. Revise e tente novamente.']);
                }
                $pending = DB::table('licensing_imports')->lockForUpdate()->find($id);
                if ($pending->state === 'complete' || $pending->manifest !== $import->manifest) {
                    return;
                }
                if (isset($manifest['revision']) && $manifest['revision'] !== $license->offer->revision) {
                    throw ValidationException::withMessages(['offer' => 'Revise o modelo alterado.']);
                }
                $currentItems = $this->offers->items($license->offer)->keyBy('id');
                foreach ($manifest['items'] as $selection) {
                    $current = $currentItems->get($selection['id']);
                    if (! $current || $current->revision !== $selection['revision']) {
                        throw ValidationException::withMessages(['items' => 'A origem foi alterada. Revise a seleção.']);
                    }
                }
                if ($copied !== []) {
                    $link = $target->courseLicenses()->where('school_license_id', $license->id)->first();
                    if (! $link) {
                        $link = new CourseLicense;
                        $link->forceFill(['course_id' => $target->id, 'licensee_school_id' => $target->school_id, 'school_license_id' => $license->id, 'attached_at' => now(), 'actor_id' => $actor->id])->save();
                    }
                    foreach ($copied as $copy) {
                        $this->materialize($target, $link, $copy, $manifest['new']);
                    }
                }
                if ($shared && $manifest['new']) {
                    $destinationStorage ??= $this->storage->brand($target->school_id);
                    app(SchoolCertificateTemplateSettings::class)->inherit($license->producer, $license->licensee, $paths);
                    $target->setRelation('school', $license->licensee);
                }
                if ($manifest['template'] ?? false) {
                    app(CommercialTemplate::class)->apply($license->offer, $target, $copied, $paths);
                }
                if ($manifest['new']) {
                    foreach (PageTextDefaults::course($target->description, $target->presentation_description) as $attribute => $value) {
                        $target->{$attribute} ??= $value;
                    }
                }
                if ($target->status === 'published') {
                    app(LicensedCourseComposition::class)->assertPublishable($target);
                }
                if (app(SchoolCapabilities::class)->exclusive() && ! app(LicensedCourseComposition::class)->hasOfficialOrigins($target)) {
                    throw ValidationException::withMessages(['course' => 'O curso precisa de um vínculo oficial.']);
                }
                if ($shared && $manifest['new'] && ($manifest['template'] ?? false) && $import->command_id === 'catalog-'.$license->offer_id) {
                    app(CoursePublishing::class)->publishCatalogImport($target, $actor);
                }
                $target->forceFill(['licensing_import_pending' => false])->save();
                DB::table('licensing_imports')->where('id', $id)->update(['state' => 'complete', 'completed_at' => now(), 'updated_at' => now()]);
                DB::table('licensing_audits')->insert(['license_id' => $license->id, 'scope_school_id' => $target->school_id, 'actor_id' => $actor->id, 'action' => 'import', 'moment' => now(), 'correlation_key' => $import->command_id, 'metadata' => json_encode(['course_id' => $target->id, 'items' => count($copied)])]);
            }, 3);
        } catch (Throwable $exception) {
            if ($paths !== [] && $destinationStorage) {
                try {
                    $this->storage->deleteUncommitted($destinationStorage->school_id, $destinationStorage->version, array_values($paths));
                } catch (Throwable) {
                    Log::warning('Falha na limpeza de cópia licenciada', ['import_id' => $id]);
                }
            }
            $failure = match (true) {
                $exception instanceof ValidationException && isset($exception->errors()['material']) => 'material_unavailable',
                $exception instanceof ValidationException && isset($exception->errors()['storage']) => 'storage_required',
                $exception instanceof ValidationException && isset($exception->errors()['file']) => 'cover_unavailable',
                $exception instanceof MediaUnavailable => $applyingTemplate ? 'cover_unavailable' : 'material_unavailable',
                $exception instanceof ValidationException => 'review_required',
                default => 'copy_failed',
            };
            DB::table('licensing_imports')->where('id', $id)->where('state', '!=', 'complete')->update(['state' => 'failed', 'failure_code' => $failure, 'updated_at' => now()]);
            Log::warning('Importação licenciada interrompida', ['import_id' => $id, 'type' => $exception::class, 'failure_code' => $failure]);
        } finally {
            $lock->release();
        }
    }

    private function materialize(Course $target, CourseLicense $link, array $copy, bool $new): void
    {
        $source = $copy['content'];
        $selection = $copy['selection'];
        $existing = $copy['existing'];
        if ($existing) {
            $content = $target->contents()->findOrFail($existing->content_id);
            if ($source->type !== $content->type) {
                throw ValidationException::withMessages(['items' => 'A substituição exige revisão.']);
            }
            if ($this->tooFree($content->access_level, $selection['free_ceiling'])) {
                throw ValidationException::withMessages(['items' => 'Restrinja o acesso local antes de atualizar o conteúdo.']);
            }
            DB::table('contents')->where('id', $content->id)->update([...($target->school->partner_since ? $source->only(['title', 'description']) : []), 'video_url' => $source->video_url, 'file_version' => $content->file_version + 1, 'updated_at' => now()]);
            $content->pages()->delete();
        } else {
            $module = null;
            if ($source->module) {
                $module = $target->modules()->where('type', $source->type)->where('title', $source->module->title)->first();
                if (! $module) {
                    $module = new Module;
                    $module->forceFill(['school_id' => $target->school_id, 'course_id' => $target->id, 'type' => $source->type, 'title' => $source->module->title, 'sort_order' => (int) $target->modules()->max('sort_order') + 1])->save();
                }
            }
            $content = Content::create(['school_id' => $target->school_id, 'course_id' => $target->id, 'module_id' => $module?->id, 'type' => $source->type, 'title' => $source->title, 'description' => $source->description, 'access_level' => $selection['free_ceiling'], 'status' => 'draft', 'sort_order' => (int) $target->contents()->where('module_id', $module?->id)->max('sort_order') + 1, 'video_url' => $source->video_url, 'material_format' => $source->type === 'pdf' ? 'images' : null]);
        }
        foreach (array_chunk($copy['pages'], 80) as $pages) {
            $attributes = ['school_id' => $target->school_id, 'content_id' => $content->id, 'created_at' => now(), 'updated_at' => now()];
            DB::table('content_pages')->insert(array_map(static fn (array $page): array => $attributes + $page, $pages));
        }
        DB::table('licensed_contents')->updateOrInsert(['content_id' => $content->id], ['course_license_id' => $link->id, 'course_id' => $target->id, 'source_key' => $selection['source_key'], 'source_revision' => $selection['revision'], 'free_ceiling' => $selection['free_ceiling'], 'imported_at' => now()]);
        if ($target->school->partner_since) {
            DB::table('partner_revisions')->insert(['content_id' => $content->id, 'source_key' => $selection['source_key'], 'revision' => $selection['revision'], 'snapshot' => Crypt::encryptString(json_encode(['pages' => $copy['pages'], 'title' => $source->title, 'description' => $source->description, 'video_url' => $source->video_url, 'ceiling' => $selection['free_ceiling']], JSON_THROW_ON_ERROR)), 'created_at' => now()]);
        }
        if ($new && ! $existing) {
            DB::table('contents')->where('id', $content->id)->update(['status' => 'published']);
        }
    }

    public function tooFree(string $level, string $ceiling): bool
    {
        $levels = ['paid' => 0, 'registered' => 1, 'public' => 2];

        return ($levels[$level] ?? 3) > ($levels[$ceiling] ?? 0);
    }
}
