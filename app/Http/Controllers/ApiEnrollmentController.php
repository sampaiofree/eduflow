<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Services\EnrollmentWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class ApiEnrollmentController extends Controller
{
    public function __invoke(Request $request, EnrollmentWriter $writer): JsonResponse
    {
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/\Aef_[0-9a-f]{64}\z/', $token), 401, 'Token inválido.');
        $hash = hash('sha256', $token);
        $school = School::where('status', 'active')->where('enrollment_api_token_hash', $hash)->first();
        abort_unless($school, 401, 'Token inválido.');

        if (RateLimiter::increment('enrollment-api:school:'.$school->id) > 60) {
            return response()->json(['message' => 'Limite de chamadas atingido.'], 429, [
                'Retry-After' => RateLimiter::availableIn('enrollment-api:school:'.$school->id),
            ]);
        }

        [$enrollment, $created] = $writer->createFromApi($school, $hash, $request->only([
            'name', 'email', 'whatsapp', 'course_id', 'plan_id', 'source', 'external_reference',
        ]));

        return response()->json([
            'enrollment_id' => $enrollment->id,
            'lead_id' => $enrollment->lead_id,
            'status' => $enrollment->status,
            'created' => $created,
        ], $created ? 201 : 200, ['Cache-Control' => 'no-store']);
    }
}
