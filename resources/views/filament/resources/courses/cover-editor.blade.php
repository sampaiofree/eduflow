@php
    $course = $field->getRecord();
    $original = $course?->cover_path && ! $course->cover_design;
    $defaultCover = \App\Services\CourseCover::DEFAULT_DESIGN;
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div wire:key="cover-editor-{{ $course?->id ?? 'new' }}-{{ (int) $original }}"
        x-data="{
            design: $wire.$entangle(@js($getStatePath())),
            defaults: @js($defaultCover),
            get selected() { return this.design || this.defaults },
            get title() { return $wire.data.title?.trim() || 'Nome do curso' },
        }">
        @if($original)
            <div x-show="!design" class="flex flex-col items-start gap-5 sm:flex-row sm:items-center">
                <img class="aspect-video w-full rounded-xl object-contain sm:w-72" alt="Capa atual do curso"
                    src="{{ route('preview.asset', [$course, 'cover', 0, 'largura' => 480, 'v' => hash('sha256', $course->cover_path)]) }}">
                <div class="space-y-3">
                    <p class="text-sm text-(--admin-muted)">A capa atual será mantida até você salvar uma nova.</p>
                    <x-filament::button type="button" icon="heroicon-o-paint-brush" x-on:click="design = { ...defaults }">Personalizar capa</x-filament::button>
                </div>
            </div>
        @endif
        <div @if($original) x-cloak x-show="design" @endif class="grid items-start gap-6 xl:grid-cols-2">
            <div class="min-w-0 space-y-3">
                <div class="overflow-hidden rounded-xl shadow-sm">
                    @include('public.cover-design', [
                        'editingCover' => true,
                        'design' => $course?->cover_design ?? $defaultCover,
                        'coverTitle' => $course?->title ?? 'Nome do curso',
                    ])
                </div>
                <p class="text-sm text-(--admin-muted)">O título acompanha o nome do curso. As quantidades de aulas e módulos aparecem automaticamente.</p>
                @if($original)
                    <x-filament::button color="gray" outlined type="button" x-on:click="design = null" icon="heroicon-o-arrow-uturn-left">Manter capa atual</x-filament::button>
                @endif
            </div>
            <div class="grid min-w-0 gap-5">
                @include('filament.design-options', ['paletteLabel' => 'Fundo'])
                <label class="grid gap-2 text-sm">
                    <span><strong class="font-semibold">Categoria</strong> <span class="text-(--admin-muted)">(opcional)</span></span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" maxlength="32" placeholder="Ex. Produtividade"
                            x-bind:value="selected.category || ''" x-on:input="design.category = $event.target.value" />
                    </x-filament::input.wrapper>
                </label>
            </div>
        </div>
    </div>
</x-dynamic-component>
