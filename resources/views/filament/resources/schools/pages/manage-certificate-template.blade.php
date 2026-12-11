<x-filament-panels::page>
    <p role="status">{{ $ready ? 'Modelo pronto para uso.' : 'Modelo incompleto. Configure a frente, nome do aluno, QR, carga horária e pelo menos um nome de curso ou certificação.' }}</p>
    <form wire:submit="save" class="grid gap-6">
        {{ $this->form }}
        <x-filament::button type="submit" class="w-fit">Salvar modelo</x-filament::button>
    </form>
</x-filament-panels::page>
