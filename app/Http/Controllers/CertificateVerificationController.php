<?php

namespace App\Http\Controllers;

use App\Models\IssuedCertificate;
use App\Models\School;
use Illuminate\Http\Response;

class CertificateVerificationController extends Controller
{
    public function __invoke(string $schoolId, string $token): Response
    {
        $headers = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer'];
        $schoolKey = filter_var($schoolId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $issued = $schoolKey === false ? null : IssuedCertificate::query()->issued()
            ->where('school_id', $schoolKey)->where('verification_token', $token)->first();
        if (! $issued) {
            return response('Certificado não encontrado.', 404, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        $school = School::findOrFail($schoolKey);
        $active = $school->status === 'active';

        return response()->view('public.certificate-verification', [
            'issued' => $active ? $issued : null,
            'school' => $school,
        ], 200, $headers);
    }
}
