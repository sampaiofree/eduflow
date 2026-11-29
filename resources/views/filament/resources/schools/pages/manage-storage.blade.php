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
        <p class="text-sm text-gray-600 dark:text-gray-400">Em CORS no R2, autorize a origem deste EduFlow ({{ request()->getSchemeAndHttpHost() }}) para GET e HEAD. Permita o cabeçalho Range e exponha Accept-Ranges, Content-Range, Content-Length, Content-Encoding e Content-Disposition. Mantenha o acesso público do bucket desativado.</p>
    </x-filament::section>
</x-filament-panels::page>
