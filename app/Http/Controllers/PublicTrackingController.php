<?php

namespace App\Http\Controllers;

use App\Services\CourseAccess;
use App\Services\CourseTracking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PublicTrackingController extends Controller
{
    public function challenge(Request $request, CourseAccess $access, string $school, string $course): JsonResponse
    {
        $access->resolve($school, $course);

        return response()->json(['csrf' => $request->session()->token()], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function preference(Request $request, CourseAccess $access, CourseTracking $tracking, string $school, string $course): Response
    {
        $record = $access->resolve($school, $course);
        abort_unless($record->school->tracking_notice_enabled || $record->school->tracking_requires_consent, 404);
        $choices = $record->school->tracking_requires_consent ? 'yes,no' : 'ack';
        $data = $request->validate(['preference' => 'required|in:'.$choices]);

        return response()->noContent(204, ['Cache-Control' => 'private, no-store'])
            ->cookie($tracking->cookieName($record), $data['preference'], 365 * 24 * 60, '/'.$school.'/', null, $request->isSecure(), true, false, 'lax');
    }

    public function store(Request $request, CourseAccess $access, CourseTracking $tracking, string $school, string $course): Response
    {
        $record = $access->resolve($school, $course);
        if (! $tracking->allowed($request, $record)) {
            return response()->noContent();
        }

        $data = $request->validate([
            'event_id' => 'required|uuid',
            'event_type' => 'required|in:page_view,pdf_open,video_open,premium_click,certificate_click,plans_view,checkout_click,registration_open,presentation_view,study_enter',
            'subject' => 'nullable|integer|min:1',
            'session' => 'required|uuid',
            'surface' => 'nullable|in:presentation,study',
        ]);
        $subject = $data['subject'] ?? null;
        $registered = $access->leadId($request, $record) !== null;
        $presentation = ($data['surface'] ?? 'study') === 'presentation';
        $studyAllowed = ! $record->requiresStudyRegistration() || $registered;
        $offers = $presentation
            ? $record->showsPresentationPlans()
            : ($studyAllowed && $access->offers($record, $registered));
        $valid = match ($data['event_type']) {
            'pdf_open', 'video_open', 'premium_click' => ($data['event_type'] === 'premium_click' && $presentation || $studyAllowed && ! $presentation) && (function () use ($record, $data, $subject, $access, $registered): bool {
                $content = $record->contents()->where('status', 'published')->find($subject);
                if ($data['event_type'] === 'premium_click') {
                    return $content?->access_level === 'paid';
                }

                return $content?->type === ($data['event_type'] === 'pdf_open' ? 'pdf' : 'video') && $access->material($content, $record, $registered);
            })(),
            'certificate_click' => ($presentation ? $offers : $studyAllowed) && $record->certificates()->where('status', 'published')->whereHas('plans', fn ($plans) => $plans->where('status', 'active')->where('plans.course_id', $record->id))->whereKey($subject)->exists(),
            'checkout_click' => $offers && $record->plans()->where('status', 'active')->whereNotNull('checkout_url')->whereKey($subject)->exists(),
            'plans_view' => $offers && $record->plans()->where('status', 'active')->exists(),
            'registration_open' => $record->acceptsRegistration() && ! $registered,
            'presentation_view' => $presentation && $record->presentation_enabled,
            'study_enter' => ! $presentation && $record->presentation_enabled && $studyAllowed,
            default => true,
        };
        abort_unless($valid, 422);
        $tracking->record($request, $record, $data['event_type'], $data['event_id'], $subject, $record->acceptsRegistration() && ! $registered);

        return response()->noContent();
    }

    public function checkout(Request $request, CourseAccess $access, CourseTracking $tracking, string $school, string $course, string $plan): RedirectResponse
    {
        $record = $access->resolve($school, $course);
        $registered = $access->leadId($request, $record) !== null;
        $available = $request->routeIs('public.presentation.checkout')
            ? $record->showsPresentationPlans()
            : ((! $record->requiresStudyRegistration() || $registered) && $access->offers($record, $registered));
        abort_unless($available, 404, '', ['Cache-Control' => 'private, no-store']);
        $offer = $record->plans()->where('status', 'active')->whereKey($plan)->firstOrFail();
        $destination = $offer->checkout_url;
        $parts = parse_url($destination ?? '');
        abort_unless(($parts['scheme'] ?? null) === 'https' && isset($parts['host']) && ! isset($parts['user']) && ! isset($parts['pass'])
            && ! preg_match('/[\x00-\x20\x7f]/', $destination), 404, 'Compra indisponível. Entre em contato com a escola.');

        return redirect()->away($tracking->checkoutUrl($destination, $tracking->attribution($request, $record)), 302, ['Cache-Control' => 'private, no-store']);
    }
}
