@php($carousel = $course->plans_layout === 'carousel')
<div @if($carousel) x-data="plansCarousel" role="region" aria-label="Planos disponíveis" aria-roledescription="carrossel" @endif @class(['min-w-0 max-w-full', 'flex flex-col-reverse gap-2 md:flex-col' => $carousel])>
    @if($carousel)
        <div x-cloak x-show="overflow" class="flex flex-wrap items-center justify-between gap-3">
            <p id="plans-swipe-hint" class="text-sm text-slate-600">Deslize para conhecer todos os planos</p>
            <div class="flex items-center gap-3">
                <button type="button" class="icon-button" aria-label="Plano anterior" aria-controls="plans-track" :disabled="atStart" @click="step(-1)"><i data-lucide="chevron-left" aria-hidden="true"></i></button>
                <span class="text-sm text-slate-600" aria-live="polite" aria-atomic="true" x-text="`${position + 1} de ${count}`"></span>
                <button type="button" class="icon-button" aria-label="Próximo plano" aria-controls="plans-track" :disabled="atEnd" @click="step(1)"><i data-lucide="chevron-right" aria-hidden="true"></i></button>
            </div>
        </div>
    @endif
    <div @if($carousel) id="plans-track" x-ref="track" tabindex="0" aria-label="Explore os planos com rolagem horizontal" @scroll.passive="sync" @endif
        @class(['plans-carousel' => $carousel, 'single-plan' => $plans->count() === 1,
            'grid items-start' => !$carousel, 'mx-auto w-full max-w-md' => !$carousel && $plans->count() === 1, 'gap-3' => !$carousel && $compactPlans,
            'gap-x-5 gap-y-10 pt-5' => !$carousel && !$compactPlans,
            'md:grid-cols-2' => !$carousel && !$compactPlans && $plans->count() > 1,
            'xl:grid-cols-3' => !$carousel && !$compactPlans && $plans->count() > 2])>
        @foreach($plans as $plan)
            @include('public.plan-card', ['plan' => $plan, 'compact' => $compactPlans])
        @endforeach
    </div>
</div>
