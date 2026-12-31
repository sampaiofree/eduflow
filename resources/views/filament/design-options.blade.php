<fieldset>
    <legend class="mb-2 text-sm font-semibold">{{ $paletteLabel }}</legend>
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
