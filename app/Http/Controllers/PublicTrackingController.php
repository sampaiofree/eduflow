<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Services\CourseAccess;
use App\Services\CourseTracking;
use App\Services\LicenseBalance;
use App\Services\LicensedCourseComposition;
use App\Services\PartnerPlatform;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;

class PublicTrackingController extends Controller
{
    public function schoolStatus(Request $request, School $school, CourseTracking $tracking): JsonResponse
    {
        $this->ensurePublicSchool($school);
        $allowed = $tracking->allowed($request, $school);
        $notice = $tracking->noticeVisible($request, $school);
        $pixel = $school->meta_pixel_id;

        return response()->json([
            'notice' => $notice,
            'declined' => ! $allowed && ! $notice,
            'pixelId' => $allowed && is_string($pixel) && preg_match(School::META_PIXEL_ID_PATTERN, $pixel) ? $pixel : null,
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function schoolChallenge(Request $request, School $school): JsonResponse
    {
        $this->ensurePublicSchool($school);

        return $this->csrfChallenge($request);
    }

    public function schoolPreference(Request $request, School $school, CourseTracking $tracking): Response
    {
        $this->ensurePublicSchool($school);

        return $this->savePreference($request, $tracking, $school);
    }

    private function ensurePublicSchool(School $school): void
    {
        abort_if($school->status !== 'active' || app(PartnerPlatform::class)->missingSupport($school), 404);
    }

    public function challenge(Request $request, CourseAccess $access, string $school, string $course): JsonResponse
    {
        $access->resolve($school, $course);

        return $this->csrfChallenge($request);
    }

    private function csrfChallenge(Request $request): JsonResponse
    {
        return response()->json(['csrf' => $request->session()->token()], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function preference(Request $request, CourseAccess $access, CourseTracking $tracking, string $school, string $course): Response
    {
        return $this->savePreference($request, $tracking, $access->resolve($school, $course)->school);
    }

    private function savePreference(Request $request, CourseTracking $tracking, School $school): Response
    {
        abort_unless($school->tracking_notice_enabled || $school->tracking_requires_consent, 404);
        $choices = $school->tracking_requires_consent ? 'yes,no' : 'ack';
        $data = $request->validate(['preference' => 'required|in:'.$choices]);

        return response()->noContent(204, ['Cache-Control' => 'private, no-store'])
            ->cookie($tracking->cookieName($school), $data['preference'], 365 * 24 * 60, '/'.$school->slug.'/', null, $request->isSecure(), true, false, 'lax');
    }

    public function store(Request $request, CourseAccess $access, CourseTracking $tracking, string $school, string $course): Response
    {
        $record = $access->resolve($school, $course);
        if (! $tracking->allowed($request, $record)) {
            return response()->noContent();
        }

        $data = $request->validate([
            'event_id' => 'required|uuid',
            'event_type' => 'required|in:page_view,pdf_open,video_open,premium_click,certificate_click,certificate_content_view,plans_view,checkout_click,registration_open,presentation_view,study_enter,upsell_view,upsell_accept,upsell_decline,upsell_dismiss',
            'subject' => 'nullable|integer|min:1',
            'session' => 'required|uuid',
            'surface' => 'nullable|in:presentation,study',
            'offer_token' => 'nullable|string|max:50000',
            'attempt_id' => 'nullable|uuid',
        ]);
        $metadata = null;
        if (str_starts_with($data['event_type'], 'upsell_')) {
            try {
                $snapshot = json_decode(Crypt::decryptString($data['offer_token'] ?? ''), true, flags: JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                abort(422);
            }
            abort_unless(($snapshot['school_id'] ?? null) === $record->school_id && ($snapshot['course_id'] ?? null) === $record->id && isset($data['attempt_id']), 422);
            $metadata = array_intersect_key($snapshot, array_flip(['source_id', 'target_id', 'source_price', 'target_price']));
            $metadata['attempt_id'] = $data['attempt_id'];
        }
        $subject = $data['subject'] ?? null;
        $registered = $access->leadId($request, $record) !== null;
        $presentation = ($data['surface'] ?? 'study') === 'presentation';
        $offers = $access->offers($record, $registered);
        $valid = match ($data['event_type']) {
            'pdf_open', 'video_open', 'premium_click' => ($data['event_type'] === 'premium_click' && $presentation || ! $presentation) && (function () use ($record, $data, $subject, $access, $registered): bool {
                $content = $record->contents()->where('status', 'published')->find($subject);
                if ($data['event_type'] === 'premium_click') {
                    return $content?->access_level === 'paid';
                }

                return $content?->type === ($data['event_type'] === 'pdf_open' ? 'pdf' : 'video') && $access->material($content, $record, $registered);
            })(),
            'certificate_click', 'certificate_content_view' => ($presentation ? $offers : true) && $record->plans()->where('school_id', $record->school_id)
                ->where('status', 'active')->where('certificate_hours', '>', 0)->whereKey($subject)
                ->whereIn('id', app(LicensedCourseComposition::class)->eligiblePlanIds($record))->exists(),
            'checkout_click' => $record->plans()->where('status', 'active')->whereKey($subject)
                ->where(fn ($query) => $query->whereNotNull('checkout_url')
                    ->orWhere(fn ($pix) => $pix->where('checkout_mode', 'pix')->whereNotNull('pix_code')))->exists(),
            'plans_view' => $record->plans()->where('status', 'active')->exists(),
            'registration_open' => $record->acceptsRegistration() && ! $registered,
            'presentation_view' => $presentation,
            'study_enter' => ! $presentation,
            default => true,
        };
        abort_unless($valid, 422);
        $tracking->record($request, $record, $data['event_type'], $data['event_id'], $subject, $record->acceptsRegistration() && ! $registered, $metadata);

        return response()->noContent();
    }

    public function checkout(Request $request, CourseAccess $access, CourseTracking $tracking, string $school, string $course, string $plan): RedirectResponse
    {
        $record = $access->resolve($school, $course);
        $offer = $record->plans()->where('status', 'active')->whereKey($plan)->firstOrFail();
        abort_unless(app(LicenseBalance::class)->admitsNewEnrollments($record) && app(LicensedCourseComposition::class)->planEligible($offer, true), 404, 'Novas matrículas temporariamente indisponíveis.');
        if ($offer->checkout_mode !== 'external') {
            return redirect()->route('public.course', ['school' => $school, 'course' => $course, 'tab' => 'planos']);
        }
        $destination = $offer->checkout_url;
        $parts = parse_url($destination ?? '');
        abort_unless(($parts['scheme'] ?? null) === 'https' && isset($parts['host']) && ! isset($parts['user']) && ! isset($parts['pass'])
            && ! preg_match('/[\x00-\x20\x7f]/', $destination), 404, 'Compra indisponível. Entre em contato com a escola.');

        return redirect()->away($tracking->checkoutUrl($destination, $tracking->attribution($request, $record)), 302, ['Cache-Control' => 'private, no-store']);
    }
}
