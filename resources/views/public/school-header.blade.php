<div class="flex min-h-18 items-center justify-between gap-4 py-3">
    <div class="flex min-w-0 items-center gap-3">
        <a href="{{ $url($tab) }}" class="icon-button shrink-0" aria-label="Voltar à lista"><i data-lucide="arrow-left"></i></a>
        <div class="min-w-0">
            @include('public.school-brand', [
                'showLogo' => true,
                'logoClass' => 'max-h-11 max-w-full object-contain md:max-w-40',
                'nameClass' => 'text-lg font-extrabold tracking-tight text-brand-ink',
            ])
        </div>
    </div>
    @include('public.support-link')
</div>
