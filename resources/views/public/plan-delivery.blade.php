@if(filled($plan->delivery_info))
    <p @class(['flex items-center gap-3 border-t border-brand/10 pt-3 text-sm leading-snug text-slate-600', 'mt-2 mb-2' => $compact, 'mt-auto mb-5' => ! $compact])>
        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand/7 text-brand-ink" aria-hidden="true"><i data-lucide="mail" class="size-6"></i></span>
        <span class="min-w-0">{{ $plan->delivery_info }}</span>
    </p>
@endif
