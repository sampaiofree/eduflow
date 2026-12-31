<?php

namespace App\Services;

use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class CertificateShowcase
{
    public function __construct(private CertificateCurriculum $curriculum, private CertificateTemplateResolver $templates, private CertificateRenderer $renderer) {}

    public function preview(Request $request, Course $course, int $planId): Response
    {
        $plan = $course->plans()->where('school_id', $course->school_id)->where('status', 'active')
            ->where('certificate_hours', '>', 0)->find($planId);
        abort_unless($plan, 404, '', ['Cache-Control' => 'private, no-store']);
        $template = $this->templates->school($course->school);
        $side = $request->query('side', 'front');
        abort_unless(app(LicensedCourseComposition::class)->planEligible($plan)
            && $this->templates->ready($template) && in_array($side, $this->renderer->sides($template), true), 404, '', ['Cache-Control' => 'private, no-store']);

        $text = [
            'course_title' => $course->title,
            'course_certificate_title' => $course->effectiveCertificateTitle(),
            'certificate_title' => $course->effectiveCertificateTitle(),
            'hours' => (string) $plan->certificate_hours,
            'curriculum' => $side === 'back' && isset($template->layout_map['curriculum'])
                ? $this->curriculum->text($course, $plan->id) : null,
        ] + CertificateRenderer::EXAMPLE;
        $revision = hash('sha256', json_encode([$template->revision(), $course->id, $plan->id, $side, $text], JSON_THROW_ON_ERROR));
        $response = response('', 200, ['Cache-Control' => 'private, no-cache'] + CertificateMedia::RESPONSE_HEADERS)->setEtag($revision);
        if ($response->isNotModified($request)) {
            return $response;
        }

        try {
            $bytes = Cache::remember('certificate-preview:'.$revision, 3600, fn (): string => $this->renderer->render($course, $template, $side, $text, preview: true, showcase: true));
        } catch (MediaUnavailable|ValidationException) {
            abort(503, 'Prévia do certificado indisponível.', ['Cache-Control' => 'private, no-store']);
        }

        return $response->setContent($bytes);
    }
}
