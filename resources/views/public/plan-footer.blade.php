<div class="mx-auto mt-8 max-w-3xl text-center">
    @if($plans->isNotEmpty())
        <section aria-labelledby="secure-purchase-title" class="px-2 py-6">
            <i data-lucide="shield-check" class="mx-auto mb-3 size-8 text-emerald-700" aria-hidden="true"></i>
            <h2 id="secure-purchase-title" class="text-xl font-semibold">Compra segura</h2>
            <p class="mx-auto mt-2 max-w-xl text-base leading-relaxed text-slate-500">Receba seu acesso por e-mail após a confirmação do pagamento.</p>
        </section>
    @endif
    @php($studyTabs = array_intersect_key($tabs, array_flip(['apostilas', 'aulas', 'certificados'])))
    @if($studyTabs)
        <nav aria-labelledby="continue-studying-title" @class(['pt-8', 'mt-4 border-t border-slate-200' => $plans->isNotEmpty()])>
            <h2 id="continue-studying-title" class="mb-5 text-xl font-semibold">Prefere continuar estudando?</h2>
            <div class="grid auto-cols-fr grid-flow-col gap-2 sm:gap-4">
                @foreach($studyTabs as $key => $label)
                    <a data-course-tab="{{ $key }}" href="{{ $url($key) }}" class="flex min-w-0 flex-col items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-1 py-4 text-xs font-medium text-brand-ink hover:bg-brand/5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand sm:text-base">
                        <i data-lucide="{{ ['apostilas' => 'book-open', 'aulas' => 'circle-play', 'certificados' => 'award'][$key] }}" class="size-6 shrink-0" aria-hidden="true"></i>
                        <span>{{ $label }}</span>
                    </a>
                @endforeach
            </div>
        </nav>
    @endif
</div>
