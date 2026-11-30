@if($registrationBar)
    @php($registrationHeadline = $course->conversionText('bar_headline'))
    <aside class="commercial-bar" aria-label="Cadastro para liberar materiais">
        <div class="page-width flex items-center gap-3 py-3">
            @if($registrationHeadline !== '')
                <p class="min-w-0 flex-1 text-sm leading-snug font-semibold">{{ $registrationHeadline }}</p>
            @endif
            <button type="button" @class(['button-primary ms-auto shrink-0 px-4', 'max-w-[48%]' => $registrationHeadline !== '']) data-register>
                <span class="min-w-0">{{ $course->conversionText('bar') }}</span>
            </button>
        </div>
    </aside>
@elseif($barPlan && $tab !== 'planos')
    <aside class="commercial-bar" aria-label="Oferta do curso"><div class="page-width flex min-h-20 items-center justify-between gap-3 py-3"><div class="min-w-0 flex-1"><p class="text-sm leading-snug font-semibold">{{ $barHeadline }}</p><p class="mt-0.5 text-xl leading-tight font-extrabold">{{ $barPlan->formattedPrice() }}</p></div><a class="button-primary max-w-[48%] shrink-0 px-4" href="{{ $url('planos') }}"><span class="min-w-0">{{ $barButtonText }}</span><i data-lucide="arrow-right" class="size-4 shrink-0"></i></a></div></aside>
@endif
