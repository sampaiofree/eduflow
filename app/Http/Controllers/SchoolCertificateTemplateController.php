<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Services\CertificateMedia;
use App\Services\CertificateRenderer;
use App\Services\CertificateTemplateResolver;
use App\Services\MediaUnavailable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SchoolCertificateTemplateController extends Controller
{
    public function __invoke(Request $request, School $school, string $side, CertificateTemplateResolver $resolver, CertificateRenderer $renderer): Response
    {
        abort_unless(Gate::allows('update', $school), 404);
        $template = $resolver->school($school);
        try {
            $bytes = $request->routeIs('preview.school-certificate.test')
                ? $renderer->preview($school, $template, $side)
                : $renderer->template($school, $template, $side);
        } catch (MediaUnavailable) {
            abort(503, 'A arte está temporariamente indisponível.', ['Cache-Control' => 'private, no-store']);
        } catch (ValidationException $exception) {
            abort(422, $exception->getMessage(), ['Cache-Control' => 'private, no-store']);
        }

        return response($bytes, 200, CertificateMedia::RESPONSE_HEADERS);
    }
}
