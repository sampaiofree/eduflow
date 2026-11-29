@if($plan->benefits || (!$compact && $plan->certificates->isNotEmpty()))
    <ul class="{{ $compact ? 'mt-2 space-y-2 border-t border-slate-100 pt-2' : 'my-5 space-y-3' }} text-sm leading-relaxed">
        @foreach($plan->benefits ?? [] as $benefit)
            <li class="flex items-start gap-2.5"><i data-lucide="check" class="mt-0.5 size-4 shrink-0 text-cta-ink" aria-hidden="true"></i><span>{{ $benefit }}</span></li>
        @endforeach
        @unless($compact)
            @include('public.plan-certificate-items', ['certificates' => $plan->certificates])
        @endunless
    </ul>
@endif
