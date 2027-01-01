@if(app(\App\Services\PartnerPlatform::class)->usesSupport($school))
    <section @class(['flex flex-wrap items-center justify-between gap-3', 'attention' => !$school->supportWhatsapp(), 'notice' => (bool) $school->supportWhatsapp()])>
        <div class="min-w-0 flex-1 basis-72 space-y-1">
            <strong>{{ $school->supportWhatsapp() ? 'WhatsApp de suporte · +'.$school->supportWhatsapp() : 'Cadastre o WhatsApp de suporte e confirme o código para liberar as páginas públicas dos cursos.' }}</strong>
            <p class="text-sm">O acesso e a recuperação de senha são feitos pelo suporte da escola. Não há envio automático de e-mail ou senha.</p>
            @if(!$school->supportWhatsapp())
                <p class="text-sm">Você já pode importar os cursos. Confirme o código de 6 dígitos para receber pedidos de matrícula pelo WhatsApp da escola.</p>
            @endif
        </div>
        {{ $this->supportWhatsappAction }}
    </section>
@endif
