<?php

namespace App\Services;

use App\Jobs\SendMetaLead;
use App\Models\Course;
use App\Models\School;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class CourseTracking
{
    public const array UTM_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];

    public function cookieName(Course|School $subject): string
    {
        return 'eduflow_tracking_'.($subject instanceof School ? $subject->id : $subject->school_id);
    }

    public function allowed(Request $request, Course|School $subject): bool
    {
        $school = $subject instanceof School ? $subject : $subject->school;
        $preference = $request->cookie($this->cookieName($school));

        return $preference !== 'no' && (! $school->tracking_requires_consent || $preference === 'yes');
    }

    public function noticeVisible(Request $request, Course|School $subject): bool
    {
        $school = $subject instanceof School ? $subject : $subject->school;
        $preference = $request->cookie($this->cookieName($school));

        return $school->tracking_requires_consent
            ? ! in_array($preference, ['yes', 'no'], true)
            : $school->tracking_notice_enabled && $preference === null;
    }

    public function attribution(Request $request, Course $course): array
    {
        return $this->allowed($request, $course) ? $this->campaignParameters($request->input()) : [];
    }

    public function navigationAttribution(Request $request, Course|School $subject): array
    {
        $school = $subject instanceof School ? $subject : $subject->school;
        if (! $this->allowed($request, $school) && ! $this->noticeVisible($request, $school)) {
            return [];
        }

        return $this->campaignParameters($request->query());
    }

    private function campaignParameters(array $input): array
    {
        $attribution = [];
        foreach (self::UTM_KEYS as $key) {
            $value = $input[$key] ?? null;
            if (is_string($value) && mb_check_encoding($value, 'UTF-8') && ! preg_match('/[\x00-\x1f\x7f]/', $value)) {
                $value = trim($value);
                if ($value !== '') {
                    $attribution[$key] = mb_substr($value, 0, 150);
                }
            }
        }

        return $attribution;
    }

    public function configurationToken(Course $course): string
    {
        return Crypt::encryptString($course->id.':'.$course->presentationConfiguration());
    }

    private function recordedConfiguration(Request $request, Course $course): string
    {
        $token = $request->input('configuration_token');
        if (is_string($token) && strlen($token) <= 512) {
            try {
                [$courseId, $configuration] = array_pad(explode(':', Crypt::decryptString($token), 2), 2, null);
                if ($courseId === (string) $course->id && $configuration !== null) {
                    return $configuration;
                }
            } catch (DecryptException) {
                // Older pages and invalid tokens use the current configuration.
            }
        }

        return $course->presentationConfiguration();
    }

    public function record(Request $request, Course $course, string $type, string $eventId, ?int $subject = null, bool $eligible = false, ?array $metadata = null): void
    {
        $session = $request->input('session');
        if (! $this->allowed($request, $course) || ! is_string($session) || ! Str::isUuid($session)) {
            return;
        }

        DB::table('analytics_events')->upsert([[
            'school_id' => $course->school_id, 'course_id' => $course->id, 'event_id' => $eventId,
            'event_type' => $type, 'session_hash' => hash('sha256', $course->school_id.':'.$session),
            'presentation_configuration' => $this->recordedConfiguration($request, $course),
            'metadata' => $metadata === null ? null : json_encode($metadata, JSON_THROW_ON_ERROR), 'capture_eligible' => $eligible, 'subject_id' => $subject,
            'source' => $this->attribution($request, $course)['utm_source'] ?? null, 'created_at' => now(),
        ]], ['school_id', 'event_id'], ['event_id']);
    }

    public function registration(Request $request, Course $course, bool $new): void
    {
        if (! $this->allowed($request, $course)) {
            return;
        }

        try {
            $eventId = (string) Str::uuid();
            $type = $course->presentation_enabled && ! $new ? 'registration_reused' : 'registration_success';
            $this->record($request, $course, $type, $eventId, eligible: true);
            $pixel = $course->meta_pixel_id ?? $course->school->meta_pixel_id;
            $hasToken = $course->meta_pixel_id ? filled($course->meta_access_token) : filled($course->school->meta_access_token);
            $browser = $request->cookie('_fbp');
            $click = $request->cookie('_fbc');
            $session = $request->input('session');
            $userData = array_filter([
                'external_id' => is_string($session) && Str::isUuid($session)
                    ? hash('sha256', 'eduflow-meta:'.$course->school_id.':'.$session) : null,
                'client_user_agent' => $request->userAgent(),
                'fbp' => is_string($browser) && preg_match('/\Afb\.\d+\.\d+\.[\w.-]{1,200}\z/', $browser) ? $browser : null,
                'fbc' => is_string($click) && preg_match('/\Afb\.\d+\.\d+\.[\w.-]{1,200}\z/', $click) ? $click : null,
            ]);
            if ($new && $pixel && $hasToken) {
                SendMetaLead::dispatch($course->id, $pixel, $eventId, now()->timestamp, $userData);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function checkoutUrl(string $destination, array $attribution): string
    {
        if ($attribution === []) {
            return $destination;
        }

        [$base, $fragment] = array_pad(explode('#', $destination, 2), 2, null);
        parse_str(parse_url($base, PHP_URL_QUERY) ?? '', $existing);
        $extra = http_build_query(array_diff_key($attribution, $existing), '', '&', PHP_QUERY_RFC3986);
        if ($extra !== '') {
            $base .= (str_contains($base, '?') ? (str_ends_with($base, '?') || str_ends_with($base, '&') ? '' : '&') : '?').$extra;
        }

        return $base.($fragment === null ? '' : '#'.$fragment);
    }
}
