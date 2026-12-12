@php($acquired = ($memberStudy ?? false) && in_array((int) $plan->id, $memberPlanIds ?? [], true))
@php($recommended = (int)$course->recommended_plan_id === (int)$plan->id)
@php($matches = $selectedCertificate && $plan->certificates->contains('id', $selectedCertificate->id))
<article id="plano-{{ $plan->id }}" @class(['plan-card', 'recommended-plan' => $recommended, 'matching-plan' => $matches, 'student-owned-plan' => $acquired]) @if($matches) data-matching-plan @endif>
    @if($compact)
        <div class="px-3 py-2.5 sm:px-4 sm:py-3">
            @if($recommended)
                <p class="mb-2 inline-flex items-center gap-1 rounded-full bg-cta px-3 py-1 text-xs font-bold text-(--cta-foreground)"><i data-lucide="star" class="size-3 shrink-0" aria-hidden="true"></i>{{ $plan->highlight_text }}</p>
            @endif
            @if($matches)
                <p class="mb-2 text-xs font-bold text-brand-ink">Inclui o certificado selecionado</p>
            @endif
            <div class="grid grid-cols-[minmax(0,1fr)_minmax(0,42%)] items-center gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,13rem)] sm:gap-4">
                <div class="flex min-w-0 items-center gap-2 sm:gap-3">
                    <div class="content-icon size-8 rounded-lg sm:size-11" aria-hidden="true"><i data-lucide="{{ $plan->certificates->isNotEmpty() ? 'award' : 'layers' }}"></i></div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                            <h2 class="text-sm leading-tight font-bold sm:text-lg">{{ $plan->name }}</h2>
                            @if(filled($plan->subtitle))<p class="text-xs leading-snug text-slate-500 sm:text-sm">{{ $plan->subtitle }}</p>@endif
                        </div>
                    </div>
                </div>
                @include('public.plan-checkout', ['showPreviewNote' => false])
            </div>
            @include('public.plan-price')
            @include('public.plan-content-totals')
            @include('public.plan-delivery')
            @if($plan->benefits)
                <details class="group mt-0.5">
                    <summary class="flex min-h-8 w-fit list-none items-center gap-1 rounded-sm text-sm font-semibold text-brand-ink [&::-webkit-details-marker]:hidden">
                        <i data-lucide="chevron-down" class="size-4 shrink-0 group-open:rotate-180" aria-hidden="true"></i>
                        <span class="group-open:hidden">Ver benefícios</span><span class="hidden group-open:inline">Ocultar benefícios</span>
                    </summary>
                    @include('public.plan-benefits')
                </details>
            @endif
        </div>
    @else
        @if($acquired)
            <div class="recommendation-label bg-emerald-700 text-white"><i data-lucide="circle-check" class="size-4" aria-hidden="true"></i>Seu plano adquirido</div>
        @elseif($recommended)<div class="recommendation-label"><i data-lucide="star" class="size-4" aria-hidden="true"></i>{{ $plan->highlight_text }}</div>@endif
        <div @class(['flex h-full flex-col p-5 md:p-6', 'pt-8 md:pt-9' => $recommended || $acquired])>
            @if($matches)<p class="mb-4 rounded-lg bg-brand/5 px-3 py-2 text-xs font-bold text-brand-ink">Inclui o certificado selecionado</p>@endif
            <div class="flex flex-wrap items-baseline gap-x-2 gap-y-1">
                <h2 class="flex items-start gap-2 text-xl font-bold">@if($memberStudy ?? false)<i data-lucide="{{ $plan->certificates->isNotEmpty() ? 'award' : 'layers' }}" class="mt-0.5 size-6 shrink-0 text-brand-ink" aria-hidden="true"></i>@endif{{ $plan->name }}</h2>
                @if($plan->subtitle)<p class="text-sm leading-snug text-slate-500">{{ $plan->subtitle }}</p>@endif
            </div>
            @include('public.plan-price')
            @include('public.plan-content-totals')
            @include('public.plan-benefits')
            @include('public.plan-delivery')
            @include('public.plan-checkout', ['showPreviewNote' => true])
        </div>
    @endif
</article>
