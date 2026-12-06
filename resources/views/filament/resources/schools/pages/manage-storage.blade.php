<x-filament-panels::page>
    <p class="text-sm text-gray-600 dark:text-gray-400">Última validação: {{ $lastVerified ?? 'Configuração pendente' }}</p>

    <form wire:submit="saveConfiguration" class="space-y-6">
        {{ $this->form }}

        @error('data.storage')
            <p role="alert" class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
        @enderror

        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit" wire:loading.attr="disabled">{{ $configurationVersion ? 'Confirmar alteração' : 'Salvar configurações' }}</x-filament::button>
            <x-filament::button color="gray" type="button" wire:click="testConnection" wire:loading.attr="disabled">Testar conexão</x-filament::button>
            <x-filament::button color="gray" type="button" wire:click="cancelConfiguration" wire:loading.attr="disabled">Cancelar</x-filament::button>
        </div>
    </form>

    <x-filament::section heading="Acesso pelo leitor de apostilas">
        <p class="text-sm text-gray-600 dark:text-gray-400">Informe o domínio público do R2 para carregar diretamente as páginas das apostilas em imagens.</p>
    </x-filament::section>
</x-filament-panels::page>
