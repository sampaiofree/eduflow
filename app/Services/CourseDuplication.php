<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Plan;
use Illuminate\Support\Facades\DB;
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
        abort_unless(app(SchoolCapabilities::class)->duplicateCourse(auth()->user(), $source), 403);
        $created = [];
        $settings = null;
        $storage = app(SchoolStorage::class);
        $files = app(CourseFiles::class);
        try {
            return $storage->serialized($source->school_id, function () use ($source, $storage, $files, &$settings, &$created): Course {
                $source = Course::lockForUpdate()->findOrFail($source->id);
                Gate::authorize('update', $source);
                abort_unless(app(SchoolCapabilities::class)->duplicateCourse(auth()->user(), $source), 403);
                $source->load(['modules', 'contents.pages', 'contents.plans', 'certificates', 'plans.certificates']);
                $copy = $source->replicate(['bar_plan_id', 'recommended_plan_id', 'cover_variants', 'meta_access_token', 'presentation_testimonials', 'first_enrolled_at', 'first_published_at', 'licensing_import_pending']);
                $copy->title = $source->title.' (cópia)';
                $copy->title = Str::limit($copy->title, 255, '');
                $copy->slug = Str::limit($source->slug, 125, '').'-copia-'.Str::lower(Str::random(8));
                $copy->status = 'draft';
                $copy->cover_path = null;
                $copy->requires_commercial_review = true;
                $copy->save();
                if ($source->school->partner_since && (app(SchoolWallet::class)->blocked($source->courseLicenses()->with('schoolLicense.offer')->get()->pluck('schoolLicense'), true) || app(SchoolWallet::class)->balance($source->school_id) < 0)) {
                    throw ValidationException::withMessages(['course' => 'Duplicação bloqueada pela licença ou saldo devedor.']);
                }
                $licenseLinks = [];
                foreach ($source->courseLicenses()->get() as $link) {
                    $newLink = $link->replicate();
                    $newLink->course_id = $copy->id;
                    $newLink->attached_at = now();
                    $newLink->actor_id = auth()->id();
                    $newLink->save();
                    $licenseLinks[$link->id] = $newLink->id;
                }
                $copyFile = function (?string $path, bool $optional = false, string $folder = 'copies', bool $ownMaterial = false) use ($source, $copy, $files, $storage, &$settings, &$created): ?string {
                    if (! $path) {
                        return null;
                    }
                    if (! $storage->authorizedPath($path, $files->prefix($source))) {
                        throw ValidationException::withMessages(['file' => 'O arquivo não pertence ao curso de origem.']);
                    }

                    if (app(LicensedMaterialMedia::class)->shared($path)) {
                        abort_unless(app(LicensedMaterialMedia::class)->authorized($source, $path), 403);

                        return $files->prefix($copy).substr($path, strlen($files->prefix($source)));
                    }
                    $settings = $ownMaterial ? $storage->requireSettings($source->school_id) : $storage->requireBrand($source->school_id);
                    $disk = $storage->disk($settings);
                    if ($optional && ! $storage->perform(fn () => $disk->fileExists($path))) {
                        return null;
                    }
                    $new = $files->prefix($copy).$folder.'/'.Str::uuid().'.'.pathinfo($path, PATHINFO_EXTENSION);
                    $created[$settings->school_id]['version'] = $settings->version;
                    $created[$settings->school_id]['paths'][] = $new;
                    if (! $storage->perform(fn () => $disk->copy($path, $new))) {
                        throw new MediaUnavailable;
                    }

                    if ($settings->school_id !== $source->school_id) {
                        $storage->track($settings, $new, $storage->metadata($settings, $new)['size']);
                    }

                    return $new;
                };
                $moduleIds = [];
                $certificateIds = [];
                $planIds = [];
                $contentCopies = [];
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
                    $item->pdf_path = $copyFile($content->pdf_path, ownMaterial: true);
                    if ($content->material_format === 'images') {
                        $item->status = 'draft';
                    }
                    $item->save();
                    $contentCopies[$content->id] = $item;
                    foreach ($content->pages as $page) {
                        $pageCopy = $page->replicate();
                        $pageCopy->image_path = $copyFile($page->image_path, ownMaterial: true);
                        $pageCopy->thumbnail_path = $page->thumbnail_path === $page->image_path ? $pageCopy->image_path : $copyFile($page->thumbnail_path, ownMaterial: true);
                        $pageCopy->reading_path = $copyFile($page->reading_path, optional: true, ownMaterial: true);
                        $item->pages()->save($pageCopy);
                    }
                    if ($licensed = $content->licensedCopy()) {
                        DB::table('licensed_contents')->insert(['course_license_id' => $licenseLinks[$licensed->course_license_id], 'course_id' => $copy->id, 'content_id' => $item->id, 'source_key' => $licensed->source_key, 'source_revision' => $licensed->source_revision, 'free_ceiling' => $licensed->free_ceiling, 'imported_at' => now()]);
                    }
                    if ($item->status !== $content->status) {
                        $item->update(['status' => $content->status]);
                    }
                }
                foreach ($source->certificates as $certificate) {
                    $item = $certificate->replicate();
                    $item->course_id = $copy->id;
                    $item->model_images = array_map(function (array $image) use ($copyFile): array {
                        $primary = $copyFile($image['path']);
                        if (isset($image['thumbnail'])) {
                            $image['thumbnail'] = $image['thumbnail'] === $image['path'] ? $primary : $copyFile($image['thumbnail']);
                        }
                        $image['path'] = $primary;

                        return $image;
                    }, $certificate->modelImages());
                    $item->issue_enabled = false;
                    if ($item->partner_review !== null) {
                        $item->partner_review = 'pending';
                    }
                    $item->template_front_path = $copyFile($certificate->template_front_path, folder: 'certificate-issuance/templates');
                    $item->template_back_path = $copyFile($certificate->template_back_path, folder: 'certificate-issuance/templates');
                    if ($item->template_front_path || $item->template_back_path) {
                        $item->status = 'draft';
                    }
                    $item->save();
                    $certificateIds[$certificate->id] = $item->id;
                }
                foreach ($source->plans as $plan) {
                    $item = $plan->replicate(['upsell_enabled', 'upsell_plan_id']);
                    $item->course_id = $copy->id;
                    $item->save();
                    $planIds[$plan->id] = $item->id;
                    $links = [];
                    foreach ($plan->certificates as $certificate) {
                        $links[$certificateIds[$certificate->id]] = ['school_id' => $copy->school_id, 'course_id' => $copy->id];
                    }
                    $item->certificates()->sync($links);
                }
                foreach ($source->plans as $plan) {
                    if (isset($planIds[$plan->upsell_plan_id])) {
                        Plan::findOrFail($planIds[$plan->id])->update(['upsell_plan_id' => $planIds[$plan->upsell_plan_id], 'upsell_enabled' => $plan->upsell_enabled]);
                    }
                }
                foreach ($source->contents as $content) {
                    $links = [];
                    foreach ($content->plans as $plan) {
                        if (isset($planIds[$plan->id])) {
                            $links[$planIds[$plan->id]] = ['school_id' => $copy->school_id, 'course_id' => $copy->id];
                        }
                    }
                    $contentCopies[$content->id]->plans()->sync($links);
                }
                $copy->cover_path = $source->coverDesign() ? null : $copyFile($source->cover_path);
                if ($copy->cover_path && $settings) {
                    $variants = [];
                    $dimensions = array_column($source->cover_variants['files'] ?? [], null, 'path');
                    foreach (app(CoverVariants::class)->paths($source, $settings) as $width => $path) {
                        $variant = ['width' => $width, 'path' => $path === $source->cover_path ? $copy->cover_path : $copyFile($path)];
                        if (isset($dimensions[$path]['height'])) {
                            $variant['height'] = $dimensions[$path]['height'];
                        }
                        $variants[] = $variant;
                    }
                    if ($variants !== []) {
                        $copy->cover_variants = ['source' => $files->imageSourceVersion($copy->cover_path, $settings), 'files' => $variants];
                    }
                }
                $copy->bar_plan_id = $planIds[$source->bar_plan_id] ?? null;
                $copy->recommended_plan_id = $planIds[$source->recommended_plan_id] ?? null;
                $copy->save();
                Log::info('Curso duplicado', ['source_course_id' => $source->id, 'course_id' => $copy->id, 'school_id' => $copy->school_id, 'user_id' => auth()->id()]);

                return $copy->unsetRelations();
            });
        } catch (Throwable $exception) {
            foreach ($created as $schoolId => $group) {
                try {
                    $storage->deleteUncommitted($schoolId, $group['version'], $group['paths']);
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
