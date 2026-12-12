<div class="flex items-center justify-between gap-3 {{ $compact ? 'mb-3 rounded-xl bg-brand/7 px-3 py-2.5 text-brand-ink' : 'flex-wrap' }}">
    <{{ $hasCourseCover ? 'h2' : 'h1' }} id="section-title" class="min-w-0 font-extrabold md:text-3xl {{ $compact ? 'text-xl sm:text-2xl' : 'text-2xl' }}">{{ $title }}</{{ $hasCourseCover ? 'h2' : 'h1' }}>
    @unless($hasCourseCover)
        @include('public.support-link')
    @endunless
</div>
