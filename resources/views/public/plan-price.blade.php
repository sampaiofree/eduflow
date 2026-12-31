@php($price = $plan->formattedPrice())
<div @class(['@container flex flex-wrap items-center justify-between gap-2', 'mt-3' => $compact, 'mt-4' => ! $compact])>
    <p @class(['whitespace-nowrap font-extrabold leading-tight tracking-tight text-slate-950', 'text-[clamp(1.5rem,9cqw,1.875rem)]' => $compact, 'text-[clamp(1.5rem,11cqw,2.5rem)]' => ! $compact])>
        <span class="text-[0.6em]">R$</span> {{ substr($price, 3, -3) }}<span class="text-[0.6em]">{{ substr($price, -3) }}</span>
    </p>
    <div class="flex items-center gap-2 rounded-lg bg-slate-100 px-2 py-1.5 text-slate-600">
        <i data-lucide="{{ $plan->checkout_mode === 'manual' ? 'headset' : 'tag' }}" class="size-4 shrink-0" aria-hidden="true"></i>
        <p class="text-xs leading-snug font-semibold">
            {{ match ($plan->checkout_mode) { 'manual' => 'Matrícula com a escola', 'pix' => 'Pix à vista', default => 'Pagamento online' } }}
        </p>
    </div>
</div>
