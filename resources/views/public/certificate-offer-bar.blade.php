<aside class="border-t border-slate-200 bg-white" aria-label="Plano do certificado selecionado"
    x-data="{ selected: {{ $certificateOptions->first()['certificate']->id }} }"
    @course:certificate-selected.window="selected = $event.detail.id">
    @foreach($certificateOptions as $option)
        @php($footerPlan = $option['plans']->firstWhere('id', $course->recommended_plan_id) ?? $option['plans']->first())
        @if($footerPlan)
            <div x-show="selected === {{ $option['certificate']->id }}" @if(!$loop->first) x-cloak @endif
                class="page-width flex min-h-14 items-center gap-3 py-2" data-certificate-footer="{{ $option['certificate']->id }}">
                <span class="min-w-0 flex-1 truncate text-sm font-bold">{{ $footerPlan->name }}</span>
                <span class="shrink-0 text-base font-extrabold">{{ $footerPlan->formattedPrice() }}</span>
                <a href="{{ $url('planos', null, ['certificado' => $option['certificate']->id]) }}#plano-{{ $footerPlan->id }}"
                    class="inline-flex min-h-10 shrink-0 items-center rounded-lg bg-cta px-3 text-sm font-bold text-(--cta-foreground)"
                    data-event="certificate_click" data-subject="{{ $option['certificate']->id }}">Ver plano</a>
            </div>
        @endif
    @endforeach
</aside>
