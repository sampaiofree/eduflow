<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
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
        $offers = $access->offers($course, $registered);
        $showRegistration = $course->capture_enabled && ! $registered;
        $data = app(CourseData::class)->get($course, $preview, $offers);
        $registrationBar = $showRegistration && $data['contents']->contains('access_level', 'registered') && ! $data['barPlan'];
        $materialAvailable = fn ($content): bool => $access->material($content, $course, $registered);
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
            if ($course->capture_enabled) {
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
        if (! $data['tabs'] && ! $preview) {
            abort(404);
        }
        $emptyPreviewSection = $preview && $offers && in_array($tab, ['planos', 'certificados'], true) && ! array_key_exists($tab, $data['tabs']);
        if (! $emptyPreviewSection && ($tab === null || ! array_key_exists($tab, $data['tabs']))) {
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
            if (! $materialAvailable($item)) {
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
        $imageSettings = fn () => once(fn () => app(SchoolStorage::class)->settings($course->school_id));
        $asset = function (string $kind, ?int $id = null, array $query = [], ?string $imagePath = null) use ($course, $preview, $imageSettings): string {
            $parameters = ['kind' => $kind, 'id' => $id ?? 0] + $query;
            if (! $preview && $imagePath !== null && ($settings = $imageSettings())) {
                $parameters['v'] = app(CourseFiles::class)->publicImageVersion($imagePath, $settings);
            }

            return $preview ? route('preview.asset', ['course' => $course] + $parameters) : route('public.asset', ['school' => $course->school->slug, 'course' => $course->slug] + $parameters);
        };
        $materialReader = null;
        if ($item?->type === 'pdf') {
            $version = ['v' => $item->file_version];
            $materialReader = ['key' => 'reading:v1:'.$course->school_id.':'.$course->id.':'.$item->id.':'.$item->file_version];
            if ($item->material_format === 'images') {
                $materialReader['pages'] = $item->pages()->pluck('id')->map(function (int $page) use ($course, $item, $preview, $version): string {
                    $parameters = ['content' => $item->id, 'page' => $page] + $version;

                    return $preview ? route('preview.material.page', ['course' => $course] + $parameters)
                        : route('public.material.page', ['school' => $course->school->slug, 'course' => $course->slug] + $parameters);
                })->all();
            } else {
                $materialReader['url'] = $asset('pdf', $item->id, $version);
            }
        }
        $hasCourseCover = ! $item && ! in_array($tab, ['planos', 'certificados'], true) && $homeVariant === 'comercial' && filled($course->cover_path);
        $coverSources = [];
        if ($homeVariant === 'comercial' && $course->cover_variants && ($settings = $imageSettings())) {
            foreach (app(CoverVariants::class)->paths($course, $settings) as $width => $path) {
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
        $imageQueue = [];
        if (! $preview && ! $item) {
            if ($homeVariant === 'comercial' && $course->cover_path && (isset($data['tabs']['apostilas']) || isset($data['tabs']['aulas']))) {
                $imageQueue[] = ['src' => $asset('cover', imagePath: $course->cover_path), 'srcset' => implode(', ', $coverSources)];
            }
            $enlargements = [];
            foreach ($data['certificates'] as $certificate) {
                foreach ($certificate->modelImages() as $index => $image) {
                    $urls = $certificateUrls($certificate, $index, $image);
                    $imageQueue[] = ['src' => $urls['url']];
                    if ($urls['full'] !== $urls['url']) {
                        $enlargements[] = ['src' => $urls['full']];
                    }
                }
            }
            $imageQueue = array_merge($imageQueue, $enlargements);
            if ($course->school->logo_path) {
                $imageQueue[] = ['src' => $asset('logo', imagePath: $course->school->logo_path)];
            }
        }

        $schoolPixelId = $course->meta_pixel_id ?? $data['school']->meta_pixel_id;
        $metaPixelId = $trackingAllowed && is_string($schoolPixelId) && preg_match(School::META_PIXEL_ID_PATTERN, $schoolPixelId) ? $schoolPixelId : null;

        return view('public.course', $data + compact('tab', 'item', 'embed', 'selectedCertificate', 'homeVariant', 'planVariant', 'certificateVariant', 'emptyPreviewSection', 'url', 'asset', 'metaPixelId', 'hasCourseCover', 'coverSources', 'certificateUrls', 'imageQueue', 'offers', 'showRegistration', 'registrationBar', 'materialAvailable', 'registrationTarget', 'registered', 'trackingAllowed', 'trackingNotice', 'attribution', 'materialReader'));
    }
}
