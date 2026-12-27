<dl @class(['grid gap-1.5 text-center @min-[15rem]:grid-cols-3', 'mt-3' => $compact, 'mt-4' => ! $compact])>
    @foreach(['video' => ['Videoaulas', 'circle-play'], 'pdf' => ['Apostilas', 'book-open']] as $type => [$label, $icon])
        <div @class(['flex min-w-0 items-center gap-1 rounded-xl bg-brand/5 px-2 text-brand-ink @min-[15rem]:flex-col @min-[15rem]:px-1', 'py-2' => $compact, 'py-1.5 @min-[18rem]:py-3' => ! $compact])>
            <dt class="order-2 text-[0.6875rem] font-medium @min-[18rem]:text-xs text-slate-700">{{ $planContentTotals[$plan->id][$type] === 1 ? rtrim($label, 's') : $label }}</dt>
            <dd class="flex items-center gap-1 text-xl font-extrabold tracking-tight" data-plan-content-type="{{ $type }}">
                <i data-lucide="{{ $icon }}" class="size-4 shrink-0" aria-hidden="true"></i>
                {{ $planContentTotals[$plan->id][$type] }}
            </dd>
        </div>
    @endforeach
    <div @class(['flex min-w-0 items-center gap-1 rounded-xl px-2 @min-[15rem]:flex-col @min-[15rem]:px-1', 'bg-cta/7 text-cta-ink' => $plan->certificates->isNotEmpty(), 'bg-slate-100 text-slate-600' => $plan->certificates->isEmpty(), 'py-2' => $compact, 'py-1.5 @min-[18rem]:py-3' => ! $compact])>
        <dt class="order-2 text-[0.6875rem] font-medium @min-[18rem]:text-xs">{{ match ($plan->certificates->count()) { 0 => 'Sem certificado', 1 => 'Certificado', default => $plan->certificates->count().' certificados' } }}</dt>
        <dd class="flex items-center gap-1 text-xl font-extrabold tracking-tight" data-plan-content-type="certificate">
            <i data-lucide="{{ $plan->certificates->isNotEmpty() ? 'award' : 'circle-x' }}" class="size-4 shrink-0" aria-hidden="true"></i>
            @if($plan->certificates->isNotEmpty())
                <span class="whitespace-nowrap">{{ $plan->certificates->max('hours') }}h</span>
            @else
                <span aria-hidden="true">—</span>
            @endif
        </dd>
    </div>
</dl>
