@if($plan->certificates->isNotEmpty())
    <ul class="my-3 divide-y divide-cta/20 rounded-xl bg-cta/7 p-3 text-sm leading-relaxed sm:p-4">
        @include('public.plan-certificate-items', ['certificates' => $plan->certificates])
    </ul>
@else
    <p class="my-3 flex items-center gap-2 text-sm text-slate-500"><i data-lucide="circle-x" class="size-4 shrink-0" aria-hidden="true"></i>Sem certificado</p>
@endif
