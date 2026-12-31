@if($school->meta_pixel_id || $school->tracking_requires_consent || $school->tracking_notice_enabled || request()->hasAny(\App\Services\CourseTracking::UTM_KEYS))
    <template data-school-tracking="{{ route('public.school.tracking.status', $school->slug) }}"
        data-challenge="{{ route('public.school.tracking.challenge', $school->slug) }}"
        data-preference="{{ route('public.school.tracking.preference', $school->slug) }}">
        @if($school->tracking_requires_consent || $school->tracking_notice_enabled)
            @include('public.tracking-notice')
        @endif
    </template>
@endif
