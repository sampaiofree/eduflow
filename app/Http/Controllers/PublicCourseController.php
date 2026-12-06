<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\School;
use App\Services\CourseAccess;
use App\Services\CourseData;
use App\Services\CourseFiles;
use App\Services\CourseTracking;
use App\Services\CoverVariants;
use App\Services\SchoolStorage;
use App\Services\VideoUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class PublicCourseController extends Controller
{
    public function __invoke(Request $request, string $school, string $course, ?string $tab = null, ?string $content = null): Response|RedirectResponse
    {
        $access = app(CourseAccess::class);
        $record = $access->resolve($school, $course);
        $leadId = $access->leadId($request, $record);
        $result = $this->renderCourse($request, $record, $tab, $content, registered: $leadId !== null);
        if ($request->query('fragmento') === 'barra') {
            abort_unless($leadId && $result instanceof View && $result->getData()['item']?->type === 'pdf', 404, '', ['Cache-Control' => 'private, no-store']);

            return response()->view('public.course-bar', $result->getData())->header('Cache-Control', 'private, no-store');
        }
        if ($result instanceof View && $leadId && $request->isMethod('GET') && ! str_contains($request->header('Sec-Purpose', ''), 'prefetch') && ! str_contains($request->header('Purpose', ''), 'prefetch')) {
            $access->recordInterest($record, $leadId, app(CourseTracking::class)->attribution($request, $record));
        }

        return ($result instanceof View ? response()->view($result->name(), $result->getData()) : $result)
            ->header('Cache-Control', 'private, no-store');
    }

    public function renderCourse(Request $request, Course $course, ?string $tab = null, ?string $content = null, bool $preview = false, bool $registered = false): View|RedirectResponse
    {
        $access = app(CourseAccess::class);
        $registered = $preview ? $request->query('acesso') === 'registrado' : $registered;
        $presentation = $course->presentation_enabled && ($tab === null || $tab === 'apresentacao');
        abort_if($tab === 'apresentacao' && ! $presentation, 404);
        abort_if(in_array($tab, ['apresentacao', 'estudar'], true) && $content !== null, 404);
        $offers = $presentation ? $course->showsPresentationPlans() : $access->offers($course, $registered);
        $showRegistration = $course->acceptsRegistration() && ! $registered;
        $tracking = app(CourseTracking::class);
        $trackingAllowed = ! $preview && $tracking->allowed($request, $course);
        $trackingNotice = ! $preview && $tracking->noticeVisible($request, $course);
        $registrationTarget = null;
        $requestedHomeVariant = $request->query('inicio');
        $explicitHomeVariant = in_array($requestedHomeVariant, array_keys(Course::HOME_VARIANTS), true) ? $requestedHomeVariant : null;
        $homeVariant = $explicitHomeVariant ?? $course->default_home_variant ?? $course->school->default_home_variant;
        $planVariant = $course->default_plan_variant ?? $course->school->default_plan_variant;
        $certificateVariant = $course->default_certificate_variant ?? $course->school->default_certificate_variant;

        $variants = $explicitHomeVariant === null ? [] : ['inicio' => $explicitHomeVariant];
        if ($preview) {
            $requestedPlanVariant = $request->query('planos');
            $requestedCertificateVariant = $request->query('certificados');
            if (in_array($requestedPlanVariant, array_keys(Course::PLAN_VARIANTS), true)) {
                $planVariant = $requestedPlanVariant;
            }
            if (in_array($requestedCertificateVariant, array_keys(Course::CERTIFICATE_VARIANTS), true)) {
                $certificateVariant = $requestedCertificateVariant;
            }
            $variants = ['inicio' => $homeVariant, 'planos' => $planVariant, 'certificados' => $certificateVariant];
            if ($course->acceptsRegistration()) {
                $variants['acesso'] = $registered ? 'registrado' : 'visitante';
            }
        }

        $attribution = $preview ? [] : $tracking->attribution($request, $course);
        $navigationAttribution = $preview ? [] : $tracking->navigationAttribution($request, $course);
        $url = function (string $section, ?int $id = null, array $query = []) use ($course, $preview, $variants, $navigationAttribution): string {
            $query = array_merge($navigationAttribution, $variants, $query);
            if ($preview) {
                return route('preview.course', ['course' => $course, 'tab' => $section, 'content' => $id] + $query);
            }

            return route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => $section, 'content' => $id] + $query);
        };
        if (! $presentation && ! $preview && $course->requiresStudyRegistration() && ! $registered) {
            abort_if($request->query('fragmento') === 'barra', 404, '', ['Cache-Control' => 'private, no-store']);

            return redirect()->to($url('apresentacao', query: array_filter([
                'destino' => $tab, 'material' => $content, 'certificado' => $request->integer('certificado') ?: null,
            ])));
        }
        $data = app(CourseData::class)->get($course, $preview, $offers);
        $registrationBar = $showRegistration && $data['contents']->contains(fn ($content) => $content->access_level === 'registered' && ($content->type !== 'pdf' || $content->material_format === 'images')) && ! $data['barPlan'];
        $materialAvailable = fn ($content): bool => $access->material($content, $course, $registered);
        $studyUrl = $url('estudar');
        if ($presentation) {
            $destination = $request->query('destino');
            $requestedItem = $data['contents']->firstWhere('id', $request->integer('material'));
            $destinationTab = $requestedItem?->type === 'pdf' ? 'apostilas' : 'aulas';
            $studyUrl = is_string($destination) && array_key_exists($destination, CourseData::TABS)
                ? $url($destination, $destinationTab === $destination ? $requestedItem?->id : null, array_filter(['certificado' => $request->integer('certificado') ?: null]))
                : $studyUrl;
            $tab = 'apresentacao';
        }
        if (! $presentation && ! $data['tabs'] && ! $preview) {
            abort(404);
        }
        $emptyPreviewSection = $preview && $offers && in_array($tab, ['planos', 'certificados'], true) && ! array_key_exists($tab, $data['tabs']);
        if (! $presentation && ! $emptyPreviewSection && ($tab === null || ! array_key_exists($tab, $data['tabs']))) {
            $first = array_key_first($data['tabs']);
            if ($first) {
                return redirect()->to($url($first));
            }
            $tab = 'apostilas';
        }
        $item = null;
        $embed = null;
        if ($content !== null) {
            abort_unless(in_array($tab, ['apostilas', 'aulas'], true), 404);
            $item = $data['contents']->firstWhere('id', (int) $content);
            abort_unless($item && $item->type === ($tab === 'apostilas' ? 'pdf' : 'video'), 404);
            if ($item->type === 'pdf' && $item->access_level !== 'paid' && $item->material_format !== 'images') {
                Log::notice('Apostila indisponível', ['school_id' => $course->school_id, 'course_id' => $course->id, 'content_id' => $item->id, 'reason' => 'pdf_desativado']);
            } elseif (! $materialAvailable($item)) {
                if ($item->access_level === 'paid' && $offers) {
                    return redirect()->to($url('planos'));
                }

                $registrationTarget = $item->access_level === 'registered' ? $url($tab, $item->id) : null;
                $item = null;
            }
            if ($item?->type === 'video') {
                $embed = app(VideoUrl::class)->embed($item->video_url);
            }
        }
        $selectedCertificate = $data['certificates']->firstWhere('id', $request->integer('certificado'));
        $storage = app(SchoolStorage::class);
        $files = app(CourseFiles::class);
        $imageSettings = fn () => once(fn () => $storage->settings($course->school_id));
        $coursePrefix = $files->prefix($course);
        $asset = function (string $kind, ?int $id = null, array $query = [], ?string $imagePath = null) use ($course, $preview, $imageSettings, $storage, $files, $coursePrefix): string {
            $parameters = ['kind' => $kind, 'id' => $id ?? 0] + $query;
            if (! $preview && $imagePath !== null && ($settings = $imageSettings())) {
                if ($settings->public_url) {
                    $prefix = $kind === 'logo' ? $files->prefix($course->school) : $coursePrefix;
                    $directUrl = $storage->publicObjectUrl($settings->public_url, $imagePath, $prefix);
                    if ($directUrl !== null) {
                        return $directUrl;
                    }
                }
                $parameters['v'] = $files->publicImageVersion($imagePath, $settings);
            }

            return $preview ? route('preview.asset', ['course' => $course] + $parameters) : route('public.asset', ['school' => $course->school->slug, 'course' => $course->slug] + $parameters);
        };
        $materialReader = null;
        if ($item?->type === 'pdf') {
            $version = ['v' => $item->file_version];
            $materialReader = ['key' => 'reading:v1:'.$course->school_id.':'.$course->id.':'.$item->id.':'.$item->file_version];
            if ($item->material_format === 'images') {
                $materialReader['failureUrl'] = $preview
                    ? route('preview.material.failure', ['course' => $course, 'content' => $item->id])
                    : route('public.material.failure', ['school' => $course->school->slug, 'course' => $course->slug, 'content' => $item->id]);
                $materialReader['version'] = $item->file_version;
                $route = $preview ? 'preview.material.page' : 'public.material.page';
                $parameters = ($preview ? ['course' => $course] : ['school' => $course->school->slug, 'course' => $course->slug])
                    + ['content' => $item->id] + $version;
                $publicUrl = ! $preview ? $imageSettings()?->public_url : null;
                $materialReader['source'] = $publicUrl ? 'r2' : 'laravel';
                $materialReader['pages'] = $item->pages()->get(['id', 'image_path', 'reading_path'])->map(function (ContentPage $page) use ($route, $parameters, $publicUrl, $storage, $coursePrefix): array {
                    if ($publicUrl && ($original = $storage->publicObjectUrl($publicUrl, $page->image_path, $coursePrefix))) {
                        $reading = $storage->publicObjectUrl($publicUrl, $page->reading_path, $coursePrefix);

                        return $reading === null ? ['url' => $original] : [
                            'url' => $reading,
                            'detailUrl' => $original,
                        ];
                    }
                    $pageParameters = ['page' => $page->id] + $parameters;
                    $original = route($route, $pageParameters);

                    return $page->reading_path === null ? ['url' => $original] : [
                        'url' => route($route, $pageParameters + ['tamanho' => 'leitura']),
                        'detailUrl' => $original,
                    ];
                })->all();
            }
        }
        $hasCourseCover = $presentation ? filled($course->cover_path) : (! $item && ! in_array($tab, ['planos', 'certificados'], true) && $homeVariant === 'comercial' && filled($course->cover_path));
        $coverSources = [];
        $coverDimensions = null;
        if ($hasCourseCover && $course->cover_variants && ($settings = $imageSettings())) {
            $coverVariants = app(CoverVariants::class);
            $coverDimensions = $coverVariants->dimensions($course, $settings);
            foreach ($coverVariants->paths($course, $settings) as $width => $path) {
                $coverSources[] = $asset('cover', query: ['largura' => $width], imagePath: $path).' '.$width.'w';
            }
        }

        $certificateUrls = function (Certificate $certificate, int $index, array $image) use ($asset): array {
            $query = $index === 0 ? [] : ['imagem' => $index + 1];
            $full = $asset('certificate', $certificate->id, $query, $image['path']);
            $small = isset($image['thumbnail']) && $image['thumbnail'] !== $image['path']
                ? $asset('certificate', $certificate->id, $query + ['tamanho' => 'miniatura'], $image['thumbnail'])
                : $full;

            return ['url' => $small, 'full' => $full];
        };
        $schoolPixelId = $course->meta_pixel_id ?? $data['school']->meta_pixel_id;
        $metaPixelId = $trackingAllowed && is_string($schoolPixelId) && preg_match(School::META_PIXEL_ID_PATTERN, $schoolPixelId) ? $schoolPixelId : null;
        $mediaOrigin = ! $preview && ($hasCourseCover || $materialReader || filled($course->school->logo_path) || $data['certificates']->isNotEmpty())
            ? $imageSettings()?->public_url
            : null;

        return view('public.course', $data + compact('presentation', 'studyUrl', 'tab', 'item', 'embed', 'selectedCertificate', 'homeVariant', 'planVariant', 'certificateVariant', 'emptyPreviewSection', 'url', 'asset', 'metaPixelId', 'hasCourseCover', 'coverSources', 'coverDimensions', 'certificateUrls', 'offers', 'showRegistration', 'registrationBar', 'materialAvailable', 'registrationTarget', 'registered', 'trackingAllowed', 'trackingNotice', 'attribution', 'materialReader', 'mediaOrigin'));
    }
}
