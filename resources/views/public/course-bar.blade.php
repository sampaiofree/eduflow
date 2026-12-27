@if($registrationBar)
    <aside class="commercial-bar" aria-label="Cadastro para liberar materiais">
        <div class="page-width flex items-center gap-3 py-3">
            <p class="min-w-0 flex-1 text-sm leading-snug font-semibold">
                {{ $course->conversionText('bar_headline') ?: 'Cadastro grátis' }}
                <span class="block text-xs font-medium">{{ $registrationSummary }}</span>
            </p>
            <button type="button" class="button-primary ms-auto max-w-[48%] shrink-0 px-2 sm:px-4" data-register aria-haspopup="dialog">
                <span class="min-w-0">{{ $course->conversionText('bar') }}</span>
            </button>
        </div>
    </aside>
@elseif($barPlan && $tab !== 'planos')
    <aside class="commercial-bar" aria-label="Oferta do curso"><div class="page-width flex min-h-20 items-center justify-between gap-3 py-3"><div class="min-w-0 flex-1"><p class="text-sm leading-snug font-semibold">{{ $barHeadline }}</p><p class="mt-0.5 text-xl leading-tight font-extrabold">{{ $barPlan->formattedPrice() }}</p></div><a class="button-primary max-w-[48%] shrink-0 px-4" href="{{ $url('planos') }}"><span class="min-w-0">{{ $barButtonText }}</span><i data-lucide="arrow-right" class="size-4 shrink-0"></i></a></div></aside>
@endif
