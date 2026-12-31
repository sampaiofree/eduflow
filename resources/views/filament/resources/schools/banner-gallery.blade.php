<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <fieldset class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <legend class="sr-only">Escolha a foto de abertura da página da escola</legend>
        @foreach(\App\Services\SchoolBanners::OPTIONS as $key => $name)
            <label class="cursor-pointer overflow-hidden rounded-xl border border-(--admin-border) has-checked:border-(--admin-primary) has-checked:ring-2 has-checked:ring-(--admin-primary) has-focus-visible:outline-2 has-focus-visible:outline-offset-4">
                <img src="{{ \App\Services\SchoolBanners::url($key) }}" alt="" class="aspect-[6/5] w-full object-cover" loading="lazy">
                <span class="flex min-h-12 items-center gap-2 px-3 py-2 text-sm font-semibold">
                    <input type="radio" name="{{ $getStatePath() }}" wire:model="{{ $getStatePath() }}" value="{{ $key }}" class="size-4 shrink-0 accent-(--admin-primary)">
                    {{ $name }}
                </span>
            </label>
        @endforeach
    </fieldset>
</x-dynamic-component>
