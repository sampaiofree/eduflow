<?php

namespace App\Services;

use App\Models\Content;
use App\Models\Course;
use App\Models\Lead;
use App\Models\LeadCourseInterest;
use App\Models\School;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CourseAccess
{
    public const array FREE_MATERIAL_FORMATS = ['images', 'external'];

    public function resolve(string $school, string $course): Course
    {
        $owner = School::where('slug', $school)->where('status', 'active')->firstOrFail();

        return $owner->courses()->where('slug', $course)->publiclyVisible()->firstOrFail()->setRelation('school', $owner);
    }

    public function cookieName(Course $course): string
    {
        return 'eduflow_access_'.$course->school_id.($course->presentation_enabled ? '_'.$course->id : '');
    }

    public function leadId(Request $request, Course $course): ?int
    {
        $token = $request->cookie($this->cookieName($course));
        if (! is_string($token) || strlen($token) !== 64) {
            return null;
        }

        return DB::table('lead_access_tokens')->where('school_id', $course->school_id)
            ->where('course_id', $course->presentation_enabled ? $course->id : null)
            ->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')
            ->where('expires_at', '>', now())->value('lead_id');
    }

    public function offers(Course $course, bool $registered): bool
    {
        return true;
    }

    /**
     * @param  Collection<int, Content>  $contents
     * @return Collection<int, Content>
     */
    public function registrationMaterials(Collection $contents): Collection
    {
        return $contents->filter(fn (Content $content): bool => $content->access_level === 'registered'
            && ($content->type === 'video' || in_array($content->material_format, self::FREE_MATERIAL_FORMATS, true)));
    }

    public function member(Request $request, School $school): ?Lead
    {
        $guard = Auth::guard('student');
        $lead = $guard->user();
        if (! $lead instanceof Lead || $lead->school_id !== $school->id || ! $lead->password
            || $lead->must_change_password || $request->session()->get('student_password_version') !== $guard->hashPasswordForCookie($lead->password)) {
            return null;
        }

        return $lead;
    }

    public function memberCourse(School $school, string $slug): Course
    {
        return $school->courses()->where('slug', $slug)->publiclyVisible()->firstOrFail()->setRelation('school', $school);
    }

    public function memberPlans(Lead $lead, Course $course): array
    {
        return $lead->enrollments()->where('school_id', $course->school_id)->where('course_id', $course->id)
            ->where('status', 'active')->distinct()->pluck('plan_id')->map(fn ($id): int => (int) $id)->all();
    }

    public function memberContentIds(Course $course, array $plans): array
    {
        return DB::table('content_plan')->where('school_id', $course->school_id)->where('course_id', $course->id)
            ->whereIn('plan_id', $plans)->distinct()->pluck('content_id')->map(fn ($id): int => (int) $id)->all();
    }

    /** @return list<int> */
    public function memberCertificateIds(Course $course, array $plans): array
    {
        return DB::table('certificate_plan')->where('school_id', $course->school_id)->where('course_id', $course->id)
            ->whereIn('plan_id', $plans)->distinct()->pluck('certificate_id')->map(fn ($id): int => (int) $id)->all();
    }

    public function material(Content $content, Course $course, bool $registered, array $paidContentIds = []): bool
    {
        if ($content->access_level === 'registered' && $content->isLicensed()) {
            if ($course->acceptsRegistration()) {
                return $registered;
            }
            $member = request()->hasSession() ? $this->member(request(), $course->school) : null;

            return $registered && $member instanceof Lead && $this->memberPlans($member, $course) !== [];
        }

        return ($content->access_level === 'paid' && in_array((int) $content->id, $paidContentIds, true))
            || $content->access_level === 'public'
            || ($content->access_level === 'registered' && (! $course->acceptsRegistration() || $registered));
    }

    public function whatsapp(string $phone): string
    {
        $phone = trim($phone);
        if (! preg_match('/\A\+?[0-9() .-]+\z/', $phone)) {
            throw ValidationException::withMessages(['whatsapp' => 'Informe um WhatsApp válido.']);
        }

        $digits = preg_replace('/\D/', '', $phone);
        if (! str_starts_with($phone, '+') && (str_starts_with($phone, '(') || in_array(strlen($digits), [10, 11], true))) {
            $digits = '55'.$digits;
        }

        if (! preg_match('/\A[1-9][0-9]{9,14}\z/', $digits)
            || (str_starts_with($digits, '55') && ! preg_match('/\A55(?:1[1-9]|2[12478]|3[1-578]|4[1-9]|5[1345]|6[1-9]|7[134579]|8[1-9]|9[1-9])(?:9[0-9]{8}|[2-9][0-9]{7})\z/', $digits))) {
            throw ValidationException::withMessages(['whatsapp' => 'Informe um WhatsApp válido com DDD.']);
        }

        return $digits;
    }

    /** @return array{token: string, new: bool} */
    public function register(Course $course, array $data, array $attribution, ?int $existingLeadId = null): array
    {
        $phone = $this->whatsapp($data['whatsapp']);

        return DB::transaction(function () use ($course, $data, $phone, $attribution, $existingLeadId): array {
            $course = Course::whereKey($course->id)->publiclyVisible()->sharedLock()->firstOrFail();
            abort_unless($course->acceptsRegistration() && $course->school->status === 'active', 404);

            $lead = $existingLeadId !== null
                ? Lead::whereKey($existingLeadId)->where('school_id', $course->school_id)->firstOrFail()
                : Lead::query()->createOrFirst(
                    ['school_id' => $course->school_id, 'whatsapp_normalized' => $phone],
                    ['name' => $data['name'], 'first_course_id' => $course->id, 'attribution' => $attribution,
                        'commercial_contact_allowed' => $data['commercial_contact_allowed'] ?? false,
                        'consent_recorded_at' => now(), 'notice_version' => $course->school->privacyNoticeVersion(),
                        'last_seen_at' => now()],
                );
            $this->recordInterest($course, $lead->id, $attribution);
            $firstRegistration = DB::table('lead_course_interests')->where('lead_id', $lead->id)
                ->where('course_id', $course->id)->whereNull('registered_at')
                ->update(['registered_at' => now(), 'attribution' => json_encode($attribution, JSON_THROW_ON_ERROR)]);
            if ($firstRegistration === 1 && $course->school->chait_enabled && $lead->commercial_contact_allowed && ! empty($data['commercial_contact_allowed'])) {
                $interest = LeadCourseInterest::where('school_id', $course->school_id)->where('lead_id', $lead->id)->where('course_id', $course->id)->firstOrFail();
                app(LeadRegistrationChaitDelivery::class)->prepare($interest, $course->school);
            }
            $token = Str::random(64);
            DB::table('lead_access_tokens')->insert([
                'school_id' => $course->school_id, 'lead_id' => $lead->id,
                'course_id' => $course->presentation_enabled ? $course->id : null, 'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(365), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return ['token' => $token, 'new' => $course->presentation_enabled ? $firstRegistration === 1 : $lead->wasRecentlyCreated];
        }, 3);
    }

    public function recordInterest(Course $course, int $leadId, array $attribution): void
    {
        $now = now();
        DB::table('lead_course_interests')->upsert([[
            'lead_id' => $leadId, 'course_id' => $course->id, 'school_id' => $course->school_id,
            'attribution' => json_encode($attribution, JSON_THROW_ON_ERROR),
            'created_at' => $now, 'updated_at' => $now,
        ]], ['lead_id', 'course_id'], ['updated_at']);
        Lead::whereKey($leadId)->where('school_id', $course->school_id)->update(['last_seen_at' => $now]);
    }
}
