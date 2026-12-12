@if($plan->benefits)
    <ul class="{{ $compact ? 'mt-2 space-y-2 border-t border-slate-100 pt-2' : 'my-5 space-y-2' }} text-sm leading-relaxed">
        @foreach($plan->benefits ?? [] as $benefit)
            <li class="flex items-start gap-2.5"><span class="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-linear-to-br from-green-400 to-green-600 text-white" aria-hidden="true"><i data-lucide="check" class="size-3.5" stroke-width="3"></i></span><span>{{ $benefit }}</span></li>
        @endforeach
    </ul>
@endif
