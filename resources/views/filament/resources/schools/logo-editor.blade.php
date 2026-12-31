@php($school = $field->getRecord())
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div x-data="{
        design: $wire.$entangle(@js($getStatePath())),
        draft: @js($school?->logo_design ?? \App\Services\SchoolLogo::DEFAULT_DESIGN),
        get selected() { return this.design || this.draft },
        get schoolName() { return $wire.data.name?.trim() || 'Nome da escola' },
    }">
        <div x-cloak x-show="!design" class="flex flex-wrap items-center gap-3">
            <x-filament::button type="button" icon="heroicon-o-paint-brush" x-on:click="design = { ...draft }">
                Criar com ícone
            </x-filament::button>
            <p class="text-sm text-(--admin-muted)">Escolha uma cor e um ícone para acompanhar o nome da escola.</p>
        </div>
        <div x-cloak x-show="design" class="grid items-start gap-6 xl:grid-cols-2">
            <div class="grid min-w-0 gap-3">
                <div class="grid min-h-32 place-items-center rounded-xl border border-(--admin-border) bg-white p-6 text-slate-900">
                    @include('public.school-logo-design', ['editingLogo' => true])
                </div>
                <p class="text-sm text-(--admin-muted)">O nome acompanha o cadastro da escola. Salve as alterações para exibir o logotipo nos cursos e na área do aluno.</p>
                @if($school?->logo_path)
                    <p class="text-sm text-(--admin-muted)">A imagem enviada fica guardada e pode ser usada de novo.</p>
                @endif
                <div>
                    <x-filament::button type="button" color="gray" outlined icon="heroicon-o-arrow-uturn-left"
                        x-on:click="draft = { ...design }; design = null">
                        {{ $school?->logo_path ? 'Voltar à imagem' : 'Remover ícone' }}
                    </x-filament::button>
                </div>
            </div>
            <div class="grid min-w-0 gap-5">
                @include('filament.design-options', ['paletteLabel' => 'Cor de fundo do ícone'])
            </div>
        </div>
    </div>
</x-dynamic-component>
