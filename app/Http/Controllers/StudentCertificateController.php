<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\IssuedCertificate;
use App\Models\Lead;
use App\Models\School;
use App\Services\CertificateIssuer;
use App\Services\CertificateMedia;
use App\Services\CourseAccess;
use App\Services\MediaUnavailable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class StudentCertificateController extends Controller
{
    public function __construct(private CourseAccess $access, private CertificateIssuer $issuer, private CertificateMedia $media) {}

    public function conference(Request $request, School $studentSchool, string $course, int $certificate): Response|RedirectResponse
    {
        [$lead, $record, $cert] = $this->context($request, $studentSchool, $course, $certificate);
        if (($issued = $this->issuer->record($lead, $record, $cert))?->isFinalized()) {
            return $this->issuedRedirect($studentSchool, $issued);
        }

        try {
            $state = $this->issuer->conference($lead, $record, $cert);
        } catch (ValidationException $exception) {
            return response()->view('public.student-certificate', [
                'school' => $studentSchool, 'course' => $record, 'certificate' => $cert,
                'unavailable' => $exception->getMessage(),
            ], 422)->header('Cache-Control', 'private, no-store');
        }

        return response()->view('public.student-certificate', $state + ['school' => $studentSchool, 'course' => $record])
            ->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, School $studentSchool, string $course, int $certificate): RedirectResponse
    {
        [$lead, $record, $cert] = $this->context($request, $studentSchool, $course, $certificate);
        $this->issuer->save($lead, $record, $cert, $request->only(['start_date', 'completion_date', 'show_cpf', 'cpf']));

        return $this->conferenceRedirect($studentSchool, $record, $cert);
    }

    public function name(Request $request, School $studentSchool, string $course, int $certificate): RedirectResponse
    {
        [$lead, $record, $cert] = $this->context($request, $studentSchool, $course, $certificate);
        $this->issuer->changeName($lead, $record, $cert, $request->only(['student_name', 'name_acknowledged']));

        return $this->conferenceRedirect($studentSchool, $record, $cert);
    }

    public function preview(Request $request, School $studentSchool, string $course, int $certificate, string $side): Response
    {
        [$lead, $record, $cert] = $this->context($request, $studentSchool, $course, $certificate);
        try {
            return response($this->issuer->studentPreview($lead, $record, $cert, $side), 200, CertificateMedia::RESPONSE_HEADERS);
        } catch (MediaUnavailable) {
            abort(503, 'A prévia está temporariamente indisponível.', ['Cache-Control' => 'private, no-store']);
        } catch (ValidationException $exception) {
            abort(422, $exception->getMessage(), ['Cache-Control' => 'private, no-store']);
        }
    }

    public function issue(Request $request, School $studentSchool, string $course, int $certificate): RedirectResponse
    {
        [$lead, $record, $cert] = $this->context($request, $studentSchool, $course, $certificate);
        if (($issued = $this->issuer->record($lead, $record, $cert))?->isFinalized()) {
            return $this->issuedRedirect($studentSchool, $issued);
        }

        $data = $request->validate([
            'confirmed' => 'accepted', 'revision' => ['required', 'string', 'size:64'],
        ], ['confirmed.accepted' => 'Confirme os dados e as informações declaradas.']);

        try {
            return $this->issuedRedirect($studentSchool, $this->issuer->issue($lead, $record, $cert, $data['revision']));
        } catch (MediaUnavailable|LockTimeoutException) {
            return $this->conferenceRedirect($studentSchool, $record, $cert)
                ->withErrors(['certificate' => 'A emissão está temporariamente indisponível. Seus dados foram preservados. Tente novamente.']);
        }
    }

    public function show(Request $request, School $studentSchool, int $issuedCertificate): Response
    {
        return response()->view('public.student-certificate', [
            'school' => $studentSchool, 'issued' => $this->owned($request, $studentSchool, $issuedCertificate),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function image(Request $request, School $studentSchool, int $issuedCertificate, string $side): Response
    {
        $issued = $this->owned($request, $studentSchool, $issuedCertificate);
        abort_unless($issued->status === 'issued', 404, '', ['Cache-Control' => 'private, no-store']);
        $path = $side === 'front' ? $issued->front_image_path : $issued->back_image_path;
        $course = $studentSchool->courses()->findOrFail($issued->course_id);
        try {
            $bytes = $this->media->read($course, $path, 'issued');
        } catch (MediaUnavailable) {
            abort(503, 'A imagem está temporariamente indisponível.', ['Cache-Control' => 'private, no-store']);
        }

        $headers = CertificateMedia::RESPONSE_HEADERS;
        if ($request->routeIs('student.certificates.download')) {
            $headers['Content-Disposition'] = 'attachment; filename="certificado-'.($side === 'front' ? 'frente' : 'verso').'.png"';
        }

        return response($bytes, 200, $headers);
    }

    /** @return array{Lead, Course, Certificate} */
    private function context(Request $request, School $school, string $slug, int $certificate): array
    {
        $lead = $this->access->member($request, $school) ?? abort(403);
        $course = $this->access->memberCourse($school, $slug);

        return [$lead, $course, $course->certificates()->where('school_id', $school->id)->findOrFail($certificate)];
    }

    private function owned(Request $request, School $school, int $id): IssuedCertificate
    {
        $lead = $this->access->member($request, $school) ?? abort(403);

        return $lead->issuedCertificates()->finalized()->where('school_id', $school->id)->findOrFail($id);
    }

    private function issuedRedirect(School $school, IssuedCertificate $issued): RedirectResponse
    {
        return redirect()->route('student.certificates.show', ['studentSchool' => $school->slug, 'issuedCertificate' => $issued->id]);
    }

    private function conferenceRedirect(School $school, Course $course, Certificate $certificate): RedirectResponse
    {
        return redirect()->route('student.study.certificates.conference', [
            'studentSchool' => $school->slug, 'course' => $course->slug, 'certificate' => $certificate->id,
        ]);
    }
}
