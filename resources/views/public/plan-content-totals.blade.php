<dl @class(['grid grid-cols-3 gap-2 sm:gap-3', 'my-3' => $compact, 'mt-5 mb-2' => ! $compact])>
    @foreach(['video' => ['Videoaulas', 'circle-play'], 'pdf' => ['Apostilas', 'book-open']] as $type => [$label, $icon])
        <div @class(['flex min-w-0 flex-col items-center justify-center gap-1 rounded-xl bg-brand/5 px-1 text-brand-ink', 'py-2' => $compact, 'py-3 sm:py-4' => ! $compact])>
            <dt class="order-2 text-xs font-medium text-slate-700 sm:text-sm">{{ $label }}</dt>
            <dd @class(['flex items-center gap-1 font-extrabold tracking-tight', 'text-xl sm:text-2xl' => $compact, 'text-xl sm:text-3xl' => ! $compact]) data-plan-content-type="{{ $type }}">
                <i data-lucide="{{ $icon }}" class="size-4 shrink-0 sm:size-5" aria-hidden="true"></i>
                {{ $planContentTotals[$plan->id][$type] }}
            </dd>
        </div>
    @endforeach
    <div @class(['flex min-w-0 flex-col items-center justify-center gap-1 rounded-xl px-1', 'bg-cta/7 text-cta-ink' => $plan->certificates->isNotEmpty(), 'bg-slate-100 text-slate-500' => $plan->certificates->isEmpty(), 'py-2' => $compact, 'py-3 sm:py-4' => ! $compact])>
        <dt class="order-2 text-xs font-medium sm:text-sm">{{ $plan->certificates->isNotEmpty() ? 'Certificado' : 'Sem certificado' }}</dt>
        <dd @class(['flex items-center gap-1 font-extrabold tracking-tight', 'text-xl sm:text-2xl' => $compact, 'text-xl sm:text-3xl' => ! $compact]) data-plan-content-type="certificate">
            <i data-lucide="{{ $plan->certificates->isNotEmpty() ? 'award' : 'circle-x' }}" class="size-4 shrink-0 sm:size-5" aria-hidden="true"></i>
            @if($plan->certificates->isNotEmpty())
                <span class="whitespace-nowrap">{{ $plan->certificates->max('hours') }}h</span>
            @else
                <span aria-hidden="true">—</span>
            @endif
        </dd>
    </div>
</dl>
