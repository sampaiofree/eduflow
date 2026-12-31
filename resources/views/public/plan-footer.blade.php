<div class="mx-auto mt-8 max-w-3xl text-center">
    @if($plans->isNotEmpty() && ($preview || $newEnrollmentsAvailable))
        @php($hasManualEnrollment = $plans->contains('checkout_mode', 'manual'))
        @php($hasPix = $plans->contains('checkout_mode', 'pix'))
        <section aria-labelledby="secure-purchase-title" class="flex items-start gap-3 rounded-2xl bg-white p-4 text-left sm:p-5">
            <i data-lucide="{{ $hasManualEnrollment || $hasPix ? 'headset' : 'shield-check' }}" class="size-6 shrink-0 text-brand-ink" aria-hidden="true"></i>
            <div class="grid gap-1">
                @if($hasManualEnrollment || $hasPix)
                    <h2 id="secure-purchase-title" class="font-bold">Como fazer sua matrícula</h2>
                    @if($hasPix)
                        <p class="text-sm leading-relaxed text-slate-600">Ao pagar com Pix, envie o comprovante pelo WhatsApp. A escola confere o pagamento e libera seu acesso.</p>
                    @endif
                    @if($hasManualEnrollment)
                        <p class="text-sm leading-relaxed text-slate-600">Nos planos com matrícula pela escola, fale com a equipe para combinar o pagamento e receber as instruções de acesso.</p>
                    @endif
                @else
                    <h2 id="secure-purchase-title" class="font-bold">Compra segura</h2>
                    @if(app(\App\Services\PartnerPlatform::class)->usesSupport($school))
                    <p class="text-sm leading-relaxed text-slate-600">Confira o plano e o valor antes de pagar. Depois, solicite seu acesso pelo WhatsApp de suporte da escola.</p>
                    @elseif($school->requiresIntegrationAccess() && ! app(\App\Services\PartnerPlatform::class)->emailReady($school))
                    <p class="text-sm leading-relaxed text-slate-600">Confira o plano, o valor e seu WhatsApp antes de pagar. Receba seu acesso pelo WhatsApp após a confirmação do pagamento.</p>
                    @else
                    <p class="text-sm leading-relaxed text-slate-600">Confira o plano, o valor e seu e-mail antes de pagar. Receba seu acesso por e-mail após a confirmação do pagamento.</p>
                    @endif
                @endif
            </div>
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
