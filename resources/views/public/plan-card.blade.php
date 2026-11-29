@php($recommended = (int)$course->recommended_plan_id === (int)$plan->id)
@php($matches = $selectedCertificate && $plan->certificates->contains('id', $selectedCertificate->id))
<article id="plano-{{ $plan->id }}" @class(['plan-card', 'recommended-plan' => $recommended, 'matching-plan' => $matches]) @if($matches) data-matching-plan @endif>
    @if($compact)
        <div class="px-3 py-2.5 sm:px-4 sm:py-3">
            @if($recommended)
                <p class="mb-2 inline-flex items-center gap-1 rounded-md bg-cta px-2 py-0.5 text-xs font-bold text-(--cta-foreground)"><i data-lucide="star" class="size-3 shrink-0" aria-hidden="true"></i>{{ $plan->highlight_text }}</p>
            @endif
            @if($matches)
                <p class="mb-2 text-xs font-bold text-brand-ink">Inclui o certificado selecionado</p>
            @endif
            <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,42%)] items-center gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,13rem)] sm:gap-4">
                <div class="flex min-w-0 items-center gap-2 sm:gap-3">
                    <div class="content-icon size-8 rounded-lg sm:size-11" aria-hidden="true"><i data-lucide="{{ $plan->certificates->isNotEmpty() ? 'award' : 'layers' }}"></i></div>
                    <div class="min-w-0">
                        <h2 class="text-sm leading-tight font-bold sm:text-lg">{{ $plan->name }}</h2>
                        <p class="mt-0.5 text-lg leading-tight font-extrabold tracking-tight text-brand-ink sm:text-2xl">{{ $plan->formattedPrice() }}</p>
                    </div>
                </div>
                @include('public.plan-checkout', ['showPreviewNote' => false])
            </div>
            @if(filled($plan->delivery_info))
                <p class="mt-2 text-xs leading-snug text-slate-600">{{ $plan->delivery_info }}</p>
            @endif
            @if($plan->certificates->isNotEmpty())
                <ul class="mt-2 space-y-2 text-sm leading-relaxed">
                    @include('public.plan-certificate-items', ['certificates' => $plan->certificates])
                </ul>
            @endif
            @if(filled($plan->subtitle) || $plan->benefits)
                <details class="group mt-0.5">
                    <summary class="flex min-h-8 w-fit list-none items-center gap-1 rounded-sm text-sm font-semibold text-brand-ink [&::-webkit-details-marker]:hidden">
                        <i data-lucide="chevron-down" class="size-4 shrink-0 group-open:rotate-180" aria-hidden="true"></i>
                        <span class="group-open:hidden">Ver benefícios</span><span class="hidden group-open:inline">Ocultar benefícios</span>
                    </summary>
                    @if(filled($plan->subtitle))
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $plan->subtitle }}</p>
                    @endif
                    @include('public.plan-benefits')
                </details>
            @endif
        </div>
    @else
        @if($recommended)<div class="recommendation-label"><i data-lucide="star" class="size-4" aria-hidden="true"></i>{{ $plan->highlight_text }}</div>@endif
        <div class="flex h-full flex-col p-5 md:p-6">
            @if($matches)<p class="mb-4 rounded-lg bg-brand/5 px-3 py-2 text-xs font-bold text-brand-ink">Inclui o certificado selecionado</p>@endif
            <h2 class="text-xl font-bold">{{ $plan->name }}</h2>
            @if($plan->subtitle)<p class="mt-2 text-sm leading-relaxed text-slate-500">{{ $plan->subtitle }}</p>@endif
            <p class="mt-5 text-[2rem] leading-tight font-extrabold tracking-tight">{{ $plan->formattedPrice() }}</p>
            @include('public.plan-benefits')
            <p class="mt-auto mb-5 border-t border-slate-100 pt-4 text-xs leading-relaxed text-slate-500">{{ $plan->delivery_info }}</p>
            @include('public.plan-checkout', ['showPreviewNote' => true])
        </div>
    @endif
</article>
