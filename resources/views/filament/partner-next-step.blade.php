@if($nextStep)
    @php
        [$title, $message, $label, $destination] = match ($nextStep) {
            'payments' => [
                $pending === 1 ? 'Uma compra aguarda a liberação do acesso' : $pending.' compras aguardam a liberação do acesso',
                'Confira os pagamentos e libere os cursos para quem já pagou.',
                'Revisar compras', \App\Filament\Pages\PartnerPayments::getUrl(),
            ],
            'email' => [
                'Reenvie o acesso aos alunos',
                'A matrícula foi feita, mas o e-mail de acesso não chegou.',
                'Ver alunos', '#avisos',
            ],
            'import' => [
                'Um curso não terminou de importar',
                'Abra o catálogo e tente importar o curso novamente.',
                'Tentar novamente', \App\Filament\Pages\PartnerCatalogPage::getUrl(),
            ],
            'support' => [
                $school->whatsapp ? 'Confirme o WhatsApp de suporte' : 'Cadastre o WhatsApp de suporte',
                match (true) {
                    $missingSupport => 'Confirme o código de 6 dígitos para liberar a página da escola e receber pedidos de matrícula pelo WhatsApp.',
                    $needsPixSupport => 'Os alunos precisam desse número para enviar o comprovante do Pix.',
                    default => 'Confirme o número para receber pedidos de matrícula manual pelo WhatsApp.',
                },
                $this->supportWhatsappAction->getLabel(), null,
            ],
            'credits' => [
                'Créditos insuficientes para novas matrículas',
                'Reponha o saldo para aceitar novas matrículas. Quem já está matriculado continua com acesso.',
                $welcome ? 'Ver meus créditos grátis' : 'Ver créditos',
                $welcome ? '#boas-vindas' : \App\Filament\Pages\PartnerCredits::getUrl(),
            ],
            'course' => [$nextCourse->title, $nextCourse->guidance, $nextCourse->setup_label, $nextCourse->setup_url],
        };
    @endphp
    <section aria-labelledby="next-title" class="flex flex-wrap items-center gap-4 rounded-xl border border-blue-200 bg-blue-50 px-4 py-5 sm:px-6 dark:border-blue-400/30 dark:bg-blue-400/10">
        <span class="hidden size-12 shrink-0 place-items-center rounded-full bg-white text-blue-700 shadow-sm sm:grid dark:bg-blue-400/15 dark:text-blue-200">
            <x-heroicon-o-arrow-right-circle class="size-7" aria-hidden="true" />
        </span>
        <div class="min-w-0 flex-1 basis-64">
            <p class="mb-1 text-sm font-semibold text-blue-700 dark:text-blue-300">Próximo passo</p>
            <h2 id="next-title">{{ $title }}</h2>
            <p class="mt-1 text-(--admin-muted)">{{ $message }}</p>
        </div>
        @if($nextStep === 'support')
            <button type="button" class="primary max-sm:w-full" wire:click="mountAction('supportWhatsapp')">
                <x-heroicon-o-chat-bubble-left-right class="size-5" aria-hidden="true" />{{ $label }}
            </button>
        @else
            <a class="primary max-sm:w-full" href="{{ $destination }}">{{ $label }} <x-heroicon-m-arrow-right class="size-4" aria-hidden="true" /></a>
        @endif
    </section>
@endif
