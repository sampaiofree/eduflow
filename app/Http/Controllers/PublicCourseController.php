<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\School;
use App\Services\CourseData;
use App\Services\VideoUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicCourseController extends Controller
{
    public function __invoke(Request $request, string $school, string $course, ?string $tab = null, ?string $content = null): View|RedirectResponse
    {
        $schoolModel = School::where('slug', $school)->where('status', 'active')->firstOrFail();
        $record = $schoolModel->courses()->where('slug', $course)->publiclyVisible()->firstOrFail();

        return $this->renderCourse($request, $record, $tab, $content);
    }

    public function renderCourse(Request $request, Course $course, ?string $tab = null, ?string $content = null, bool $preview = false): View|RedirectResponse
    {
        $data = app(CourseData::class)->get($course, $preview);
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
        }

        $url = function (string $section, ?int $id = null, array $query = []) use ($course, $preview, $variants): string {
            $query = array_merge($variants, $query);
            if ($preview) {
                return route('preview.course', ['course' => $course, 'tab' => $section, 'content' => $id] + $query);
            }

            return route('public.course', ['school' => $course->school->slug, 'course' => $course->slug, 'tab' => $section, 'content' => $id] + $query);
        };
        if (! $data['tabs'] && ! $preview) {
            abort(404);
        }
        $emptyPreviewSection = $preview && in_array($tab, ['planos', 'certificados'], true) && ! array_key_exists($tab, $data['tabs']);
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
            if (! $item->is_free) {
                return redirect()->to($url('planos'));
            }
            if ($item->type === 'video') {
                $embed = app(VideoUrl::class)->embed($item->video_url);
            }
        }
        $selectedCertificate = $data['certificates']->firstWhere('id', $request->integer('certificado'));
        $asset = function (string $kind, ?int $id = null, array $query = []) use ($course, $preview): string {
            $parameters = ['kind' => $kind, 'id' => $id ?? 0] + $query;

            return $preview ? route('preview.asset', ['course' => $course] + $parameters) : route('public.asset', ['school' => $course->school->slug, 'course' => $course->slug] + $parameters);
        };

        $schoolPixelId = $data['school']->meta_pixel_id;
        $metaPixelId = ! $preview && is_string($schoolPixelId) && preg_match(School::META_PIXEL_ID_PATTERN, $schoolPixelId) ? $schoolPixelId : null;

        return view('public.course', $data + compact('tab', 'item', 'embed', 'selectedCertificate', 'homeVariant', 'planVariant', 'certificateVariant', 'emptyPreviewSection', 'url', 'asset', 'metaPixelId'));
    }
}
