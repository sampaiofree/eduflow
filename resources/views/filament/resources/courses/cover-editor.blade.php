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
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold">Fundo</legend>
                    <div class="grid grid-cols-4 gap-2 sm:grid-cols-8">
                        @foreach(\App\Services\CourseCover::PALETTES as $key => $name)
                            <button type="button" data-palette="{{ $key }}" aria-label="{{ $name }}" title="{{ $name }}"
                                x-bind:aria-pressed="selected.palette === '{{ $key }}'" x-on:click="design.palette = '{{ $key }}'"
                                class="course-swatch grid min-h-11 cursor-pointer place-items-center rounded-lg text-white transition-shadow aria-pressed:ring-2 aria-pressed:ring-(--admin-focus) aria-pressed:ring-offset-2 aria-pressed:ring-offset-(--admin-surface)">
                                <x-heroicon-m-check class="size-5" x-show="selected.palette === '{{ $key }}'" x-cloak />
                            </button>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold">Ícone</legend>
                    <div class="grid grid-cols-5 gap-2 sm:grid-cols-8">
                        @foreach(\App\Services\CourseCover::ICONS as $key => $name)
                            <button type="button" title="{{ $name }}" aria-label="{{ $name }}"
                                x-bind:aria-pressed="selected.icon === '{{ $key }}'" x-on:click="design.icon = '{{ $key }}'"
                                class="grid min-h-11 cursor-pointer place-items-center rounded-lg border border-(--admin-border) text-(--admin-muted) transition-colors hover:bg-(--admin-row-hover) aria-pressed:border-blue-600 aria-pressed:bg-blue-50 aria-pressed:text-blue-700 dark:aria-pressed:border-blue-400 dark:aria-pressed:bg-blue-400/10 dark:aria-pressed:text-blue-300">
                                <x-dynamic-component :component="'heroicon-o-'.$key" class="size-6" />
                            </button>
                        @endforeach
                    </div>
                </fieldset>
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
