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
        abort_if($schoolKey === false, 404, '', $headers);
        $issued = IssuedCertificate::query()->issued()->where('school_id', $schoolKey)->where('verification_token', $token)->first();
        abort_unless($issued, 404, '', $headers);
        $school = School::findOrFail($schoolKey);
        $active = $school->status === 'active';

        return response()->view('public.certificate-verification', [
            'issued' => $active ? $issued : null,
            'school' => $school,
        ], 200, $headers);
    }
}
