@php
    $acquired = ($memberStudy ?? false) && in_array((int) $plan->id, $memberPlanIds ?? [], true);
    $canRequestEnrollment = $preview || ($newEnrollmentsAvailable && in_array($plan->id, $eligiblePlanIds, true));
    $recommended = $memberStudy ? (int) $course->recommended_plan_id === (int) $plan->id : $featuredPlan?->is($plan);
    $matchLabel = match (true) {
        $selectedCertificate?->is($plan) => 'Inclui o certificado selecionado',
        isset($selectedContent) && in_array($plan->id, $matchingPlanIds ?? [], true) => $selectedContent->type === 'video' ? 'Inclui a aula selecionada' : 'Inclui a apostila selecionada',
        default => null,
    };
@endphp
<article id="plano-{{ $plan->id }}" tabindex="-1" aria-labelledby="plano-titulo-{{ $plan->id }}" @class(['plan-card @container min-w-0', 'recommended-plan' => $recommended, 'matching-plan' => $matchLabel, 'student-owned-plan' => $acquired]) @if($matchLabel) data-matching-plan @endif>
    @if($compact)
        <div class="flex h-full flex-col p-3 sm:p-4">
            @if($recommended)
                <p class="mb-2 inline-flex items-center gap-1 self-start rounded-full bg-cta px-3 py-1 text-xs font-bold text-(--cta-foreground)"><i data-lucide="star" class="size-3 shrink-0" aria-hidden="true"></i>{{ $plan->highlight_text }}</p>
            @endif
            @if($matchLabel)
                <p class="mb-2 text-xs font-bold text-brand-ink">{{ $matchLabel }}</p>
            @endif
            <div class="flex min-w-0 items-center gap-2 sm:gap-3">
                <div class="content-icon size-9 rounded-lg sm:size-11" aria-hidden="true"><i data-lucide="{{ $plan->certificate_hours ? 'award' : 'layers' }}"></i></div>
                <div class="min-w-0">
                    <h2 id="plano-titulo-{{ $plan->id }}" class="text-base leading-tight font-bold sm:text-lg">{{ $plan->name }}</h2>
                    @if(filled($plan->subtitle))<p class="mt-1 text-sm leading-snug text-slate-600">{{ $plan->subtitle }}</p>@endif
                </div>
            </div>
            @include('public.plan-price')
            @include('public.plan-content-totals')
            @if($plan->benefits)
                <details class="group">
                    <summary class="flex min-h-11 w-fit list-none items-center gap-1 rounded-sm text-sm font-semibold text-brand-ink [&::-webkit-details-marker]:hidden">
                        <i data-lucide="chevron-down" class="size-4 shrink-0 group-open:rotate-180" aria-hidden="true"></i>
                        <span class="group-open:hidden">Ver benefícios ({{ count($plan->benefits) }})</span><span class="hidden group-open:inline">Ocultar benefícios</span>
                    </summary>
                    @include('public.plan-benefits')
                </details>
            @endif
            <div class="mt-auto pt-2">
                @include('public.plan-delivery')
                @include('public.plan-checkout', ['showPreviewNote' => false])
            </div>
        </div>
    @else
        <div class="flex h-full flex-col px-4 pt-7 pb-4 sm:px-5 sm:pt-8 sm:pb-5">
            @if($acquired)
                <div class="recommendation-label bg-emerald-700 text-white"><i data-lucide="circle-check" class="size-4 shrink-0" aria-hidden="true"></i>Seu plano adquirido</div>
            @elseif($recommended)
                <div class="recommendation-label"><i data-lucide="star" class="size-4 shrink-0" aria-hidden="true"></i>{{ $plan->highlight_text }}</div>
            @endif
            @if($matchLabel)<p class="mb-3 rounded-lg bg-brand/5 px-3 py-2 text-sm font-bold text-brand-ink">{{ $matchLabel }}</p>@endif
            <div class="grid gap-1">
                <h2 id="plano-titulo-{{ $plan->id }}" class="flex items-start gap-2 text-xl font-extrabold tracking-tight">@if($memberStudy ?? false)<i data-lucide="{{ $plan->certificate_hours ? 'award' : 'layers' }}" class="mt-0.5 size-6 shrink-0 text-brand-ink" aria-hidden="true"></i>@endif{{ $plan->name }}</h2>
                @if($plan->subtitle)<p class="text-sm leading-snug text-slate-600">{{ $plan->subtitle }}</p>@endif
            </div>
            @include('public.plan-price')
            @include('public.plan-content-totals')
            @if($memberStudy)
                @include('public.plan-benefits')
                <div class="mt-auto pt-2">
                    @include('public.plan-delivery')
                    @include('public.plan-checkout', ['showPreviewNote' => true])
                </div>
            @else
                <div class="mt-4">
                    @include('public.plan-checkout', ['showPreviewNote' => true])
                </div>
                @include('public.plan-delivery')
                @include('public.plan-benefits')
            @endif
        </div>
    @endif
</article>
