@php
    $carousel = $course->plans_layout === 'carousel';
    $featuredPlan = !$memberStudy && $newEnrollmentsAvailable && in_array($course->recommended_plan_id, $eligiblePlanIds, true)
        ? $plans->firstWhere('id', $course->recommended_plan_id)
        : null;
@endphp
<div @if($carousel) x-data="plansCarousel" role="region" aria-label="Planos disponíveis" aria-roledescription="carrossel" @endif @class(['min-w-0 max-w-full', 'sales-plans' => !$memberStudy])>
    @if(!$memberStudy && $plans->count() > 1)
        @php
            $comparisonTotals = [];
            $comparisonBenefits = [];
            $compareCertificates = $plans->contains(fn (\App\Models\Plan $option): bool => $option->certificates->isNotEmpty());
            foreach ($plans as $option) {
                $totals = $planContentTotals[$option->id];
                $optionCertificates = $option->certificates;
                $comparisonTotals[$option->id] = array_filter([
                    'video' => $totals['video'] ? $totals['video'].($totals['video'] === 1 ? ' aula' : ' aulas') : null,
                    'pdf' => $totals['pdf'] ? $totals['pdf'].($totals['pdf'] === 1 ? ' apostila' : ' apostilas') : null,
                    'certificates-'.implode('-', $optionCertificates->modelKeys()) => match ($optionCertificates->count()) {
                        0 => $compareCertificates ? 'Sem certificado' : null,
                        1 => 'Certificado de '.$optionCertificates->first()->hours.'h',
                        default => $optionCertificates->count().' certificados de até '.$optionCertificates->max('hours').'h',
                    },
                ]);
                $comparisonBenefits[$option->id] = array_unique($option->benefits ?? []);
            }
            $commonTotals = array_intersect_assoc(...$comparisonTotals);
            $commonBenefits = array_intersect(...$comparisonBenefits);
        @endphp
        <div class="mb-2">
            @if($plans->count() <= 3)
                <nav aria-label="Ir para um plano" class="mb-1 grid auto-cols-fr grid-flow-col gap-1.5 md:gap-3 xl:hidden">
                    @foreach($plans as $option)
                        <a href="#plano-{{ $option->id }}" @class([
                            'flex min-w-0 flex-col items-center justify-center gap-1 rounded-xl border px-1 py-2 text-center transition hover:border-brand-ink',
                            'border-brand-ink bg-brand/5 text-brand-ink' => $featuredPlan?->is($option),
                            'border-slate-200 bg-white text-slate-700' => !$featuredPlan?->is($option),
                        ])>
                            <span class="line-clamp-2 text-xs font-semibold">{{ $option->name }}</span>
                            <span class="inline-flex flex-wrap items-center justify-center gap-1 text-sm font-extrabold">
                                @if($featuredPlan?->is($option))<i data-lucide="star" class="size-3.5 fill-current" aria-hidden="true"></i><span class="sr-only">Sugestão da escola</span>@endif
                                {{ $option->formattedPrice() }}
                            </span>
                        </a>
                    @endforeach
                </nav>
            @elseif($featuredPlan)
                <a href="#plano-{{ $featuredPlan->id }}" class="flex min-h-12 items-center gap-2 rounded-xl border border-brand/20 bg-brand/5 px-3 py-2 text-sm font-bold text-brand-ink">
                    <i data-lucide="star" class="size-4 shrink-0 fill-current" aria-hidden="true"></i>
                    <span>Sugestão da escola · {{ $featuredPlan->name }} · {{ $featuredPlan->formattedPrice() }}</span>
                    <i data-lucide="arrow-right" class="ms-auto size-4 shrink-0" aria-hidden="true"></i>
                </a>
            @endif
            <details class="group">
                <summary class="flex min-h-11 w-fit cursor-pointer list-none items-center gap-2 text-sm font-bold text-brand-ink [&::-webkit-details-marker]:hidden">
                    <i data-lucide="layers" class="size-4" aria-hidden="true"></i>Comparar planos<i data-lucide="chevron-down" class="size-4 group-open:rotate-180" aria-hidden="true"></i>
                </summary>
                @if($commonTotals || $commonBenefits)
                    <div class="mb-2 grid gap-1 rounded-xl bg-brand/5 p-3 text-sm text-slate-700">
                        <p class="font-bold text-brand-ink">Em todos os planos</p>
                        @if($commonTotals)<p>{{ implode(' · ', $commonTotals) }}</p>@endif
                        @if($commonBenefits)
                            <ul class="grid gap-1">
                                @foreach($commonBenefits as $benefit)
                                    <li class="flex items-start gap-2"><i data-lucide="check" class="mt-0.5 size-4 shrink-0 text-brand-ink" aria-hidden="true"></i>{{ $benefit }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif
                <div @class(['mb-4 grid gap-2 md:grid-cols-2', 'xl:grid-cols-3' => $plans->count() > 2])>
                    @foreach($plans as $option)
                        @php
                            $specificTotals = array_diff_key($comparisonTotals[$option->id], $commonTotals);
                            $specificBenefits = array_diff($comparisonBenefits[$option->id], $commonBenefits);
                        @endphp
                        <a href="#plano-{{ $option->id }}" @class([
                            'grid min-w-0 content-start gap-1.5 rounded-xl border bg-white p-3 text-sm hover:bg-brand/5',
                            'border-brand-ink' => $featuredPlan?->is($option),
                            'border-slate-200' => !$featuredPlan?->is($option),
                        ])>
                            <span class="flex flex-wrap items-center justify-between gap-x-2 font-bold text-brand-ink">
                                <span>{{ $option->name }}</span>
                                <span class="inline-flex items-center gap-1">{{ $option->formattedPrice() }}<i data-lucide="arrow-right" class="size-4 shrink-0" aria-hidden="true"></i></span>
                            </span>
                            @if(filled($option->subtitle))<span class="font-semibold">{{ $option->subtitle }}</span>@endif
                            @if($specificTotals)<span class="font-medium text-slate-700">{{ implode(' · ', $specificTotals) }}</span>@endif
                            @if($specificBenefits)
                                <ul class="grid gap-1 text-slate-700">
                                    @foreach($specificBenefits as $benefit)
                                        <li class="flex items-start gap-2"><i data-lucide="check" class="mt-0.5 size-4 shrink-0 text-brand-ink" aria-hidden="true"></i>{{ $benefit }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </a>
                    @endforeach
                </div>
            </details>
        </div>
    @endif
    @if($carousel)
        <div x-cloak x-show="overflow" class="flex items-center justify-between gap-3 px-1">
            <p id="plans-swipe-hint" class="text-xs leading-snug font-medium text-slate-600 sm:text-sm">Deslize para conhecer todos os planos</p>
            <div class="flex shrink-0 items-center gap-2">
                <button type="button" class="icon-button" aria-label="Plano anterior" aria-controls="plans-track" :disabled="atStart" @click="step(-1)"><i data-lucide="chevron-left" aria-hidden="true"></i></button>
                <span class="text-sm text-slate-600" aria-live="polite" aria-atomic="true" x-text="`${position + 1} de ${count}`"></span>
                <button type="button" class="icon-button" aria-label="Próximo plano" aria-controls="plans-track" :disabled="atEnd" @click="step(1)"><i data-lucide="chevron-right" aria-hidden="true"></i></button>
            </div>
        </div>
    @endif
    <div @if($carousel) id="plans-track" @if($featuredPlan && !$selectedCertificate && !isset($selectedContent)) data-initial-plan="plano-{{ $featuredPlan->id }}" @endif x-ref="track" tabindex="0" aria-label="Explore os planos com rolagem horizontal" @scroll.passive="sync" @endif
        @class(['plans-carousel' => $carousel, 'single-plan' => $plans->count() === 1,
            'grid' => !$carousel, 'mx-auto w-full max-w-md' => !$carousel && $plans->count() === 1, 'gap-3' => !$carousel && $compactPlans,
            'gap-x-5 gap-y-10 pt-5' => !$carousel && !$compactPlans,
            'md:grid-cols-2' => !$carousel && !$compactPlans && $plans->count() > 1,
            'xl:grid-cols-3' => !$carousel && !$compactPlans && $plans->count() > 2])>
        @foreach($plans as $plan)
            @include('public.plan-card', ['plan' => $plan, 'compact' => $compactPlans])
        @endforeach
    </div>
</div>
