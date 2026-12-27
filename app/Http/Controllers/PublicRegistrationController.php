<?php

namespace App\Http\Controllers;

use App\Services\CourseAccess;
use App\Services\CourseTracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicRegistrationController extends Controller
{
    public function challenge(Request $request, CourseAccess $access, string $school, string $course): JsonResponse
    {
        $record = $access->resolve($school, $course);
        abort_unless($record->acceptsRegistration(), 404);

        return response()->json(['csrf' => $request->session()->token()], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request, CourseAccess $access, CourseTracking $tracking, string $school, string $course): JsonResponse
    {
        $record = $access->resolve($school, $course);
        abort_unless($record->acceptsRegistration(), 404);
        $data = $request->validate(['name' => 'required|string|max:255', 'whatsapp' => 'required|string|max:40', 'commercial_contact_allowed' => 'accepted'], ['commercial_contact_allowed.accepted' => 'Autorize a escola a enviar ofertas pelo WhatsApp para se inscrever.']);
        $existingLeadId = $access->leadId($request, $record);
        $attribution = $tracking->attribution($request, $record);
        $result = $access->register($record, $data, $attribution, $existingLeadId);
        if ($existingLeadId === null) {
            $tracking->registration($request, $record, $result['new']);
        }

        $materials = $access->registrationMaterials($record->contents()->where('status', 'published')->where('access_level', 'registered')
            ->orderBy('sort_order')->orderBy('id')->get(['id', 'type', 'access_level', 'material_format']));
        $unlocked = $materials->countBy('type');
        $first = $materials->firstWhere('type', 'video') ?? $materials->first();
        $response = response()->json([
            'message' => $record->conversionText('success'),
            'unlocked' => ['pdf' => (int) ($unlocked['pdf'] ?? 0), 'video' => (int) ($unlocked['video'] ?? 0)],
            'start_url' => $first ? route('public.course', [
                'school' => $school, 'course' => $course, 'tab' => $first->type === 'video' ? 'aulas' : 'apostilas', 'content' => $first->id,
            ] + $attribution) : null,
        ], headers: ['Cache-Control' => 'private, no-store']);
        if ($result) {
            $response->cookie($access->cookieName($record), $result['token'], 365 * 24 * 60, ($record->presentation_enabled ? '/'.$school.'/'.$course : '/'.$school.'/'), null, $request->isSecure(), true, false, 'lax');
        }

        return $response;
    }
}
