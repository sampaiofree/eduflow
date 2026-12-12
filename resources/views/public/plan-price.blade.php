<div @class(['@container grid grid-cols-2 items-center gap-2 sm:gap-3', 'mt-3' => $compact, 'mt-5' => ! $compact])>
    <p @class(['relative min-w-0 justify-self-start whitespace-nowrap font-extrabold leading-tight tracking-tight text-cta', 'text-[clamp(1.5rem,9cqw,1.875rem)]' => $compact, 'text-[clamp(1.75rem,12cqw,3rem)]' => ! $compact])>
        <span class="text-[0.6em]">R$</span> {{ substr($plan->formattedPrice(), 3, -3) }}<span class="text-[0.6em]">{{ substr($plan->formattedPrice(), -3) }}</span>
        <svg class="absolute top-0 -right-5 size-6 text-lime-600" viewBox="0 0 28 28" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" aria-hidden="true"><path d="M5 9 7 2M14 14 21 7M19 23 26 21" /></svg>
    </p>
    <div class="flex min-w-0 items-center justify-center gap-1 rounded-2xl bg-cta/7 px-1.5 py-2.5 text-cta-ink @min-[24rem]:gap-2 @min-[24rem]:px-3">
        <i data-lucide="tag" class="size-4 shrink-0 @min-[24rem]:size-6" aria-hidden="true"></i>
        <p class="border-l border-cta/20 pl-1 text-[clamp(0.625rem,3.4cqw,0.875rem)] leading-snug @min-[24rem]:pl-2">
            <strong class="block whitespace-nowrap font-bold">Pagamento único</strong>
            <span class="block whitespace-nowrap text-slate-600">Sem mensalidade</span>
        </p>
    </div>
</div>
