<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Services\CertificateMedia;
use App\Services\CertificateRenderer;
use App\Services\MediaUnavailable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CertificateTemplateController extends Controller
{
    public function __invoke(Request $request, Course $course, int $certificate, string $side, CertificateRenderer $renderer): Response
    {
        Gate::authorize('update', $course);
        $record = $course->certificates()->where('school_id', $course->school_id)->findOrFail($certificate);
        if ($record->partner_review === null || ! $request->routeIs('preview.certificate.test')) {
            $record->template_mode = 'custom';
        }

        try {
            $bytes = $request->routeIs('preview.certificate.test')
                ? $renderer->preview($course, $record, $side)
                : $renderer->template($course, $record, $side);
        } catch (MediaUnavailable) {
            abort(503, 'A arte está temporariamente indisponível.', ['Cache-Control' => 'private, no-store']);
        } catch (ValidationException $exception) {
            abort(422, $exception->getMessage(), ['Cache-Control' => 'private, no-store']);
        }

        if ($record->partner_review !== null && $request->routeIs('preview.certificate.test')) {
            session(['partner_preview.'.$record->id.'.'.$side => $record->reviewRevision()]);
        }

        return response($bytes, 200, CertificateMedia::RESPONSE_HEADERS);
    }
}
