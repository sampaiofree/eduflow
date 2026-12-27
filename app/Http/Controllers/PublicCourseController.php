<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\Content;
use App\Models\ContentPage;
use App\Models\Course;
use App\Models\Lead;
use App\Models\Plan;
use App\Models\School;
use App\Services\CertificateIssuer;
use App\Services\CertificateShowcase;
use App\Services\CourseAccess;
use App\Services\CourseData;
use App\Services\CourseFiles;
use App\Services\CourseTracking;
use App\Services\CoverVariants;
use App\Services\LicenseBalance;
use App\Services\LicensedCourseComposition;
use App\Services\PlanUpsell;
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

    public function memberStudy(Request $request, School $studentSchool, string $course, ?string $tab = null, ?string $content = null): Response|RedirectResponse
    {
        $access = app(CourseAccess::class);
        $lead = $access->member($request, $studentSchool);
        if (! $lead) {
            return redirect()->route('student.login', $studentSchool->slug);
        }
        $record = $access->memberCourse($studentSchool, $course);
        $plans = $access->memberPlans($lead, $record);
        abort_if($plans === [], 404);
        $result = $this->renderCourse($request, $record, $tab, $content, registered: true, memberPlanIds: $plans, member: $lead);

        return ($result instanceof View ? response()->view($result->name(), $result->getData()) : $result)
            ->header('Cache-Control', 'private, no-store');
    }

    public function renderCourse(Request $request, Course $course, ?string $tab = null, ?string $content = null, bool $preview = false, bool $registered = false, array $memberPlanIds = [], ?Lead $member = null): View|RedirectResponse
    {
        $access = app(CourseAccess::class);
        $registered = $preview ? $request->query('acesso') === 'registrado' : $registered;
        $memberStudy = $memberPlanIds !== [];
        $presentation = ! $memberStudy && ($tab === null || $tab === 'apresentacao');
        abort_if($tab === 'apresentacao' && ! $presentation, 404);
        abort_if(in_array($tab, ['apresentacao', 'estudar'], true) && $content !== null, 404);
        $offers = $access->offers($course, $registered);
        $showRegistration = $course->acceptsRegistration() && ! $registered;
        $tracking = app(CourseTracking::class);
        $trackingAllowed = ! $memberStudy && ! $preview && $tracking->allowed($request, $course);
        $trackingNotice = ! $memberStudy && ! $preview && $tracking->noticeVisible($request, $course);
        $registrationTarget = null;
        $homeVariant = Course::DEFAULT_HOME_VARIANT;
        $planVariant = 'completos';
        $variants = [];
        if ($preview && $course->acceptsRegistration()) {
            $variants['acesso'] = $registered ? 'registrado' : 'visitante';
        }

        $attribution = $preview ? [] : $tracking->attribution($request, $course);
        $navigationAttribution = $preview ? [] : $tracking->navigationAttribution($request, $course);
        $url = function (string $section, ?int $id = null, array $query = []) use ($course, $preview, $variants, $navigationAttribution, $memberStudy): string {
            $query = array_merge($navigationAttribution, $variants, $query);
            if ($preview) {
                return route('preview.course', ['course' => $course, 'tab' => $section, 'content' => $id] + $query);
            }

            if ($memberStudy) {
                return route('student.study.course', ['studentSchool' => $course->school->slug, 'course' => $course->slug, 'tab' => $section, 'content' => $id] + $query);
            }

            return route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => $section, 'content' => $id] + $query);
        };
        $acquiredCertificateIds = $member ? $access->memberCertificateIds($course, $memberPlanIds) : [];
        $issuedCertificateIds = $member ? $member->issuedCertificates()->finalized()->where('school_id', $course->school_id)
            ->where('course_id', $course->id)->pluck('id', 'certificate_id')->all() : [];
        $disabledCertificateIds = $member ? $member->issuedCertificates()->where('status', 'disabled')
            ->where('school_id', $course->school_id)->where('course_id', $course->id)->pluck('certificate_id')->all() : [];
        $data = app(CourseData::class)->get($course, $preview, $offers, $acquiredCertificateIds, array_keys($issuedCertificateIds));
        if ($tab === 'planos') {
            $data['plans'] = $course->plans;
        }
        if ($memberStudy) {
            $data['barPlan'] = null;
            $acquiredPlans = $course->plans()->whereIn('id', $memberPlanIds)->with(['certificates' => fn ($query) => $query->where('status', 'published')->orderBy('sort_order')->orderBy('id')])->get();
            $highestAcquiredPrice = $acquiredPlans->max('price_cents');
            $data['plans'] = $data['plans']->merge($acquiredPlans)
                ->filter(fn (Plan $plan): bool => in_array((int) $plan->id, $memberPlanIds, true) || $plan->price_cents > $highestAcquiredPrice)
                ->values();
            if ($data['plans']->isNotEmpty()) {
                $data['tabs']['planos'] = 'Planos';
            }
        }
        $paidContentIds = $memberStudy ? $access->memberContentIds($course, $memberPlanIds) : [];
        if ($memberStudy || $preview) {
            $data['contents']->loadExists('pages');
        }
        $materialUnavailable = fn ($item): bool => $item->type === 'pdf'
            ? ($item->material_format === 'external' ? blank($item->external_material_url) : ($item->material_format !== 'images' || ! $item->pages_exists))
            : ! app(VideoUrl::class)->embed($item->video_url);
        $unavailableItem = false;
        $registrationCounts = $showRegistration ? $access->registrationMaterials($data['contents'])->countBy('type') : collect();
        $registrationBar = $registrationCounts->isNotEmpty();
        $registrationSummary = collect([
            'video' => ['aula', 'aulas'], 'pdf' => ['apostila', 'apostilas'],
        ])->map(function (array $labels, string $type) use ($registrationCounts): ?string {
            $count = $registrationCounts->get($type, 0);

            return $count ? $count.' '.$labels[$count === 1 ? 0 : 1] : null;
        })->filter()->join(' e ');
        $materialAvailable = fn ($content): bool => ($preview && $content->access_level === 'paid' && ! $materialUnavailable($content)) || $access->material($content, $course, $registered, $paidContentIds);
        if ($presentation) {
            $tab = 'apresentacao';
        }
        if (! $presentation && ! $data['tabs'] && ! $preview && $tab !== 'planos') {
            abort(404);
        }
        $emptyPreviewSection = $preview && $offers && in_array($tab, ['planos', 'certificados'], true) && ! array_key_exists($tab, $data['tabs']);
        if (! $presentation && $tab !== 'planos' && ! $emptyPreviewSection && ($tab === null || ! array_key_exists($tab, $data['tabs']))) {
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
            if ($item->type === 'pdf' && $item->access_level !== 'paid' && ! in_array($item->material_format, ['images', 'external'], true)) {
                Log::notice('Apostila indisponível', ['school_id' => $course->school_id, 'course_id' => $course->id, 'content_id' => $item->id, 'reason' => 'pdf_desativado']);
            } elseif (! $materialAvailable($item)) {
                if ($item->access_level === 'paid' && $offers) {
                    return redirect()->to($url('planos'));
                }

                $registrationTarget = $item->access_level === 'registered' ? $url($tab, $item->id) : null;
                $item = null;
            }
            $unavailableItem = ($memberStudy || $preview) && $item && $materialAvailable($item) && $materialUnavailable($item);
            if (! $unavailableItem && $item?->type === 'video') {
                $embed = app(VideoUrl::class)->embed($item->video_url);
            }
        }
        $selectedCertificate = $data['certificates']->firstWhere('id', $request->integer('certificado'));
        $storage = app(SchoolStorage::class);
        $files = app(CourseFiles::class);
        $imageSettings = fn () => once(fn () => $storage->brand($course->school_id));
        $coursePrefix = $files->prefix($course);
        $asset = function (string $kind, ?int $id = null, array $query = [], ?string $imagePath = null) use ($course, $preview, $imageSettings, $storage, $files, $coursePrefix, $member): string {
            if ($member && $kind === 'certificate') {
                return route('student.study.certificate-model', ['studentSchool' => $course->school->slug, 'course' => $course->slug, 'certificate' => $id] + $query);
            }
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
        if (! $unavailableItem && $item?->type === 'pdf') {
            $version = ['v' => $item->file_version];
            $materialReader = ['key' => 'reading:v1:'.$course->school_id.':'.$course->id.':'.$item->id.':'.$item->file_version];
            if ($item->material_format === 'images') {
                $courseParameters = $preview ? ['course' => $course] : [
                    $memberStudy ? 'studentSchool' : 'school' => $course->school->slug, 'course' => $course->slug,
                ];
                $failureRoute = match (true) {
                    $preview => 'preview.material.failure',
                    $memberStudy => 'student.study.failure',
                    default => 'public.material.failure',
                };
                $materialReader['failureUrl'] = route($failureRoute, $courseParameters + ['content' => $item->id]);
                $materialReader['version'] = $item->file_version;
                $route = match (true) {
                    $preview => 'preview.material.page',
                    $memberStudy => 'student.study.page',
                    default => 'public.material.page',
                };
                $parameters = $courseParameters + ['content' => $item->id] + $version;
                $publicUrl = ! $preview && ! $memberStudy && ! $item->isLicensed() ? $imageSettings()?->public_url : null;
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
        $hasCourseCover = $presentation || (! $item && $tab !== 'planos' && $homeVariant === 'comercial');
        $usesCoverImage = $hasCourseCover && ! $course->coverDesign();
        $coverSources = [];
        $coverDimensions = null;
        if ($usesCoverImage && $course->cover_variants && ($settings = $imageSettings())) {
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
        $mediaOrigin = ! $preview && ($usesCoverImage || $materialReader || filled($course->school->logo_path) || $data['certificates']->isNotEmpty())
            ? $imageSettings()?->public_url
            : null;
        $canIssueCertificate = fn (Certificate $certificate): bool => (bool) $imageSettings() && app(CertificateIssuer::class)->configured($certificate);

        $previewUpsells = [];
        if ($preview) {
            foreach ($course->plans as $plan) {
                $offer = app(PlanUpsell::class)->offer($plan);
                if ($offer) {
                    unset($offer['source_checkout'], $offer['target_checkout']);
                    $previewUpsells[$plan->id] = $offer;
                }
            }
        }

        if ($memberStudy) {
            $data['contents'] = $data['contents']->filter(fn (Content $content): bool => $access->material($content, $course, $registered, $paidContentIds))->values();
        }

        $eligiblePlanIds = app(LicensedCourseComposition::class)->eligiblePlanIds($course);
        $commercialPlans = $course->plans->whereIn('id', $eligiblePlanIds);
        if ($presentation) {
            $certificateIds = $commercialPlans->flatMap(fn (Plan $plan): array => $plan->certificates->modelKeys());
            $data['certificates'] = $data['certificates']->whereIn('id', $certificateIds);
        }
        $selectedContent = null;
        $matchingPlanIds = [];
        if (! $memberStudy && $tab === 'planos') {
            if (! $selectedCertificate && $request->integer('conteudo')) {
                $selectedContent = $data['contents']->where('access_level', 'paid')->firstWhere('id', $request->integer('conteudo'));
                if ($selectedContent) {
                    $matchingPlanIds = $selectedContent->plans()->wherePivot('school_id', $course->school_id)
                        ->wherePivot('course_id', $course->id)->whereIn('plans.id', $commercialPlans->modelKeys())
                        ->pluck('plans.id')->all();
                }
            }
            if ($course->plan_page_description === null && $course->school->plan_purchase_notice === null
                && $data['plans']->contains('checkout_mode', 'manual')) {
                $data['planPageIntroduction']['description'] = 'Confira o que cada plano inclui e como fazer sua matrícula.';
            }
        }
        $data['certificateOptions'] = ! $memberStudy && $tab === 'certificados'
            ? app(CertificateShowcase::class)->options($course, $data['certificates'], $commercialPlans) : collect();

        $newEnrollmentsAvailable = app(LicenseBalance::class)->admitsNewEnrollments($course);
        $data += compact('selectedContent', 'matchingPlanIds', 'registrationSummary');
        $data['showPlanLink'] = ! $memberStudy && $offers && $newEnrollmentsAvailable && $commercialPlans->isNotEmpty();
        if (! $newEnrollmentsAvailable || ($data['barPlan'] && ! in_array($data['barPlan']->id, $eligiblePlanIds, true))) {
            $data['barPlan'] = null;
        }

        return view('public.course', $data + compact('eligiblePlanIds', 'newEnrollmentsAvailable', 'previewUpsells', 'presentation', 'tab', 'item', 'embed', 'selectedCertificate', 'homeVariant', 'planVariant', 'emptyPreviewSection', 'url', 'asset', 'metaPixelId', 'hasCourseCover', 'coverSources', 'coverDimensions', 'certificateUrls', 'offers', 'showRegistration', 'registrationBar', 'materialAvailable', 'registrationTarget', 'registered', 'trackingAllowed', 'trackingNotice', 'attribution', 'materialReader', 'mediaOrigin', 'memberStudy', 'memberPlanIds', 'materialUnavailable', 'unavailableItem', 'acquiredCertificateIds', 'issuedCertificateIds', 'disabledCertificateIds', 'canIssueCertificate'));
    }
}
