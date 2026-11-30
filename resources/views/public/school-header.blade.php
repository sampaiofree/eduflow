<div class="flex min-h-15 items-center justify-between gap-3 py-2">
    <div class="flex min-w-0 flex-1 items-center gap-3">
        <a href="{{ $url($tab) }}" class="icon-button shrink-0" aria-label="Voltar à lista"><i data-lucide="arrow-left"></i></a>
        <p class="min-w-0 truncate text-sm font-semibold text-brand-ink" title="{{ $course->title }}">{{ $course->title }}</p>
    </div>
    @include('public.support-link')
</div>
