<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}
        <x-filament::button type="submit" wire:loading.attr="disabled">Salvar configuração</x-filament::button>
    </form>
    @if($offer = $this->offer())
        <x-filament::section heading="Pacotes">
            <div class="space-y-4">
                @foreach($this->packages() as $package)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 pb-3">
                        <div>
                            <p class="font-semibold">{{ $package->label }} · {{ $package->quantity }} créditos</p>
                            <p class="text-sm text-gray-600">{{ $package->is_free ? 'Gratuito' : 'R$ '.number_format($package->price_cents / 100, 2, ',', '.') }} · {{ $package->validity_days ? $package->validity_days.' dias' : 'Sem vencimento' }} · {{ $package->enabled ? 'Disponível' : 'Retirado' }}</p>
                            @if(!$package->is_free && !app(\App\Services\LicensingOfferWriter::class)->paidReady($package))
                                <p class="text-sm text-gray-600">Conecte o pagamento para liberar os créditos automaticamente.</p>
                            @endif
                        </div>
                        <x-filament::button color="gray" type="button" wire:click="mountAction('package', {id: {{ $package->id }}})">Editar</x-filament::button>
                    </div>
                @endforeach
                {{ $this->packageAction }}
            </div>
        </x-filament::section>
        @unless($offer->producer->smtp_enabled && $offer->producer->smtp_verified_at)
            <x-filament::section heading="Configure o envio da sua escola">
                <p class="mb-3 text-sm">Teste o e-mail para enviar convites de ativação.</p>
                <x-filament::button tag="a" :href="$this->integrationsUrl()">Configurar envio</x-filament::button>
            </x-filament::section>
        @endunless
    @endif
</x-filament-panels::page>
