@if(filled($plan->delivery_info))
    <p @class(['flex gap-3 text-sm leading-snug text-slate-600', 'items-center border-t border-brand/10 pt-3' => $compact || $memberStudy, 'mt-2 mb-2' => $compact, 'mt-auto mb-5' => ! $compact && $memberStudy, 'mt-3 items-start whitespace-pre-line' => ! $compact && ! $memberStudy])>
        <span class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-brand/7 text-brand-ink" aria-hidden="true"><i data-lucide="{{ $plan->checkout_mode === 'manual' ? 'headset' : 'mail' }}" class="size-4"></i></span>
        <span class="min-w-0">{{ $plan->delivery_info }}</span>
    </p>
@endif
