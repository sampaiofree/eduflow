<x-filament-panels::page>
    <form wire:submit="save" class="space-y-5">
        {{ $this->form }}
        <div class="flex flex-wrap items-center gap-3">
            <x-filament::button type="submit" :color="$offer ? 'gray' : 'primary'" wire:loading.attr="disabled">Salvar configuração</x-filament::button>
            @unless($offer)
                <p class="text-sm text-(--admin-muted)">Salve a seleção para liberar a opção Disponibilizar para escolas.</p>
            @endunless
        </div>
    </form>

    @if($offer)
        @if($this->catalogAction->isVisible())
            <x-filament::section heading="Vitrine de escolas">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="min-w-0 flex-1 basis-64 space-y-2">
                        @if($this->getRecord()->status === 'archived')
                            <x-filament::badge color="warning" class="w-fit">Curso arquivado</x-filament::badge>
                            <p class="text-sm">Desarquive o curso para exibi-lo na vitrine.</p>
                        @elseif(!$hasContent)
                            <x-filament::badge color="warning" class="w-fit">Sem conteúdo na vitrine</x-filament::badge>
                            <p class="text-sm">Publique uma aula ou apostila e inclua o item no conteúdo licenciado.</p>
                        @elseif($materials && $materials['state'] !== 'ready')
                            <div class="space-y-2" role="status" @if($materials['state'] === 'pending') wire:poll.10s @endif>
                                @if($materials['state'] === 'failed')
                                    <x-filament::badge color="danger" class="w-fit">Erro na preparação</x-filament::badge>
                                    <p class="text-sm">Confira os arquivos das apostilas e a conexão com o armazenamento.</p>
                                    <x-filament::button color="gray" wire:click="retryMaterials" wire:loading.attr="disabled">Tentar novamente</x-filament::button>
                                @else
                                    <x-filament::badge color="warning" class="w-fit">Em preparação</x-filament::badge>
                                @endif
                                <p class="text-sm">{{ $materials['ready'] }} de {{ $materials['total'] }} apostilas atualizadas.</p>
                                <p class="text-sm">{{ $materials['available'] ? 'As escolas podem usar a última versão pronta enquanto a atualização é preparada.' : 'A seleção será liberada automaticamente quando todas as apostilas estiverem prontas.' }}</p>
                            </div>
                        @elseif($offer->catalog_status === 'available')
                            <x-filament::badge color="success" class="w-fit">Disponível no catálogo</x-filament::badge>
                            <p class="text-sm">{{ $offer->commercial_template ? 'As parceiras podem adicionar o curso com os planos de venda sem gastar créditos.' : 'Ative o modelo de venda em Gerenciar vitrine para permitir a seleção do curso.' }}</p>
                        @else
                            <x-filament::badge color="gray" class="w-fit">{{ match ($offer->catalog_status) {
                                'partial' => 'Bloqueio parcial', 'commercial' => 'Bloqueio comercial', default => 'Fora da vitrine'
                            } }}</x-filament::badge>
                            <p class="text-sm">Para aparecer no catálogo das parceiras, basta ter uma aula ou apostila publicada e válida. Pacotes e envio de e-mail são opcionais.</p>
                        @endif
                    </div>
                    {{ $this->catalogAction }}
                </div>
            </x-filament::section>
        @endif

        @if ($globalUrl)
            <x-filament::section heading="Créditos globais">
                <p class="text-sm">Os pacotes globais valem para todos os cursos. As parceiras podem importar conteúdos mesmo sem saldo.</p>
                <div class="mt-3 flex flex-wrap gap-4">
                    <x-filament::link :href="$globalUrl">Gerenciar pacotes de créditos</x-filament::link>
                    <x-filament::link :href="$settingsUrl">Ajustar créditos de uma parceira</x-filament::link>
                </div>
            </x-filament::section>
        @endif

        <details class="space-y-4" @if(!$globalUrl || $packages->isNotEmpty() || $offer->enabled) open @endif>
            <summary class="cursor-pointer py-2 text-sm font-semibold">Pacotes específicos deste curso e página de venda</summary>
        <x-filament::section heading="Pacotes de créditos">
            <div class="space-y-4">
                <p class="text-sm">Ofereça créditos gratuitos ou pagos na página deste curso.</p>
                @foreach($packages as $package)
                    <div wire:key="package-{{ $package->id }}" class="flex flex-wrap items-center justify-between gap-3 border-b border-(--admin-border) pb-3">
                        <div class="min-w-0 wrap-anywhere">
                            <p class="font-semibold">{{ $package->label }} · {{ $package->quantity }} créditos</p>
                            <p class="text-sm text-(--admin-muted)">
                                {{ $package->is_free ? 'Gratuito' : 'R$ '.number_format($package->price_cents / 100, 2, ',', '.') }}
                                · {{ $package->validity_days ? $package->validity_days.' dias' : 'Sem vencimento' }}
                                · {{ !$package->enabled ? 'Retirado' : ($package->published_at ? 'Publicado' : 'Aguardando publicação') }}
                            </p>
                            @if($needsPayment->has($package->id))
                                <p class="text-sm text-amber-800 dark:text-amber-300">Conecte o pagamento para liberar os créditos automaticamente.</p>
                            @endif
                        </div>
                        <x-filament::button color="gray" type="button" wire:click="mountAction('package', {id: {{ $package->id }}})">Editar</x-filament::button>
                    </div>
                @endforeach
                {{ $this->packageAction }}
            </div>
        </x-filament::section>

        <x-filament::section heading="Página de pacotes">
            <div class="space-y-4">
                <x-filament::badge :color="$pageAvailable ? 'success' : ($offer->enabled ? 'warning' : 'gray')" class="w-fit">{{ $pageAvailable ? 'Página publicada' : ($offer->enabled ? 'Página indisponível' : 'Página não publicada') }}</x-filament::badge>
                <p class="text-sm">Para publicar, escolha conteúdo, disponibilize ao menos um pacote e teste o envio de e-mails da escola.</p>
                @unless($offer->producer->smtp_enabled && $offer->producer->smtp_verified_at)
                    <x-filament::link :href="$this->integrationsUrl()">Configurar envio de e-mails</x-filament::link>
                @endunless
                <div class="flex flex-wrap gap-3">
                    {{ $this->publishAction }}
                    {{ $this->previewAction }}
                    {{ $this->coverAction }}
                    @if($pageAvailable)
                        {{ $this->copyLinkAction }}
                    @endif
                    @if($offer->enabled)
                        {{ $this->withdrawAction }}
                    @endif
                </div>
            </div>
        </x-filament::section>
        </details>
    @endif
</x-filament-panels::page>
