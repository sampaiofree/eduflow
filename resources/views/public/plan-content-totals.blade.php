<dl @class(['grid grid-cols-2 gap-3', 'my-3' => $compact, 'mt-5 mb-2' => ! $compact])>
    @foreach(['video' => ['Videoaulas', 'circle-play'], 'pdf' => ['Apostilas', 'book-open']] as $type => [$label, $icon])
        <div @class(['flex min-w-0 flex-col items-center justify-center rounded-xl bg-brand/5 text-brand-ink', 'gap-1 p-2' => $compact, 'gap-2 p-4' => ! $compact])>
            <dt class="order-2 text-sm font-medium text-slate-700">{{ $label }}</dt>
            <dd @class(['flex items-center gap-2 font-extrabold tracking-tight', 'text-2xl' => $compact, 'text-3xl sm:text-4xl' => ! $compact]) data-plan-content-type="{{ $type }}">
                <i data-lucide="{{ $icon }}" class="size-6 shrink-0" aria-hidden="true"></i>
                {{ $planContentTotals[$plan->id][$type] }}
            </dd>
        </div>
    @endforeach
</dl>
