@if($plan->checkout_mode === 'pix')
    @if(!$acquired && ($preview || filled($school->supportWhatsapp())))
        <div class="my-3 space-y-1 rounded-xl bg-brand/7 p-3 text-sm leading-relaxed text-brand-ink">
            <p>Envie o comprovante pelo WhatsApp. A escola confere o Pix e faz sua matrícula manualmente.</p>
            @unless($preview)
                <a class="font-semibold underline underline-offset-4" href="{{ app(\App\Services\PixCheckout::class)->receiptUrl($plan, $course) }}" target="_blank" rel="noopener noreferrer">Já paguei, enviar comprovante<span class="sr-only"> do plano {{ $plan->name }}</span></a>
            @endunless
        </div>
    @endif
@elseif($plan->checkout_mode === 'manual' && !$acquired && ($preview || $school->supportWhatsapp()))
    @if($canRequestEnrollment)
        <p class="my-3 rounded-xl bg-brand/7 p-3 text-sm leading-relaxed text-brand-ink">Combine o pagamento pelo WhatsApp. A escola confirma o recebimento e faz sua matrícula.</p>
    @endif
@elseif(app(\App\Services\PartnerPlatform::class)->usesSupport($school))
    <div class="my-3 space-y-2 rounded-xl bg-brand/7 p-3 text-sm leading-relaxed text-brand-ink">
        <p><strong>Acesso pelo WhatsApp da escola</strong></p>
        <p>Após o pagamento, solicite seu acesso ao suporte. Não há envio automático de senha.</p>
        @if(!$preview && $school->supportWhatsapp())
            <a class="font-semibold underline underline-offset-4" href="https://wa.me/{{ $school->supportWhatsapp() }}?text={{ rawurlencode('Olá! Já paguei o plano '.$plan->name.' do curso '.$course->title.' e preciso de ajuda com o acesso.') }}" target="_blank" rel="noopener noreferrer">Já paguei, solicitar acesso</a>
        @endif
    </div>
@elseif(filled($plan->delivery_info))
    <p @class(['flex gap-3 text-sm leading-snug text-slate-600', 'items-center border-t border-brand/10 pt-3' => $compact || $memberStudy, 'mt-2 mb-2' => $compact, 'mt-auto mb-5' => ! $compact && $memberStudy, 'mt-3 items-start whitespace-pre-line' => ! $compact && ! $memberStudy])>
        <span class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-brand/7 text-brand-ink" aria-hidden="true"><i data-lucide="{{ $plan->checkout_mode === 'manual' ? 'headset' : 'mail' }}" class="size-4"></i></span>
        <span class="min-w-0">{{ $plan->delivery_info }}</span>
    </p>
@endif
