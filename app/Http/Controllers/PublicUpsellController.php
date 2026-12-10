<?php

namespace App\Http\Controllers;

use App\Services\CourseAccess;
use App\Services\PlanUpsell;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class PublicUpsellController extends Controller
{
    public function show(Request $request, CourseAccess $access, PlanUpsell $upsell, string $school, string $course, string $plan): JsonResponse
    {
        $record = $access->resolve($school, $course);
        $source = $record->plans()->where('status', 'active')->findOrFail($plan);
        $offer = $upsell->offer($source);
        $token = $offer ? Crypt::encryptString(json_encode($offer, JSON_THROW_ON_ERROR)) : null;
        if ($offer) {
            unset($offer['source_checkout'], $offer['target_checkout']);
        }

        return response()->json(['offer' => $offer, 'token' => $token], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function confirm(Request $request, CourseAccess $access, PlanUpsell $upsell, string $school, string $course, string $plan): JsonResponse
    {
        $data = $request->validate(['token' => 'required|string|max:50000', 'choice' => 'required|in:accept,decline']);
        $record = $access->resolve($school, $course);
        $source = $record->plans()->where('status', 'active')->findOrFail($plan);
        try {
            $previous = json_decode(Crypt::decryptString($data['token']), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(422);
        }
        $offer = $upsell->offer($source);
        if ($offer !== $previous) {
            return response()->json(['message' => 'A oferta foi atualizada. Confira as informações e escolha novamente.'], 409, ['Cache-Control' => 'private, no-store']);
        }
        $final = $data['choice'] === 'accept' ? $offer['target_id'] : $source->id;

        return response()->json(['url' => route('public.checkout', ['school' => $school, 'course' => $course, 'plan' => $final]), 'plan_id' => $final], headers: ['Cache-Control' => 'private, no-store']);
    }
}
