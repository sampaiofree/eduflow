@if (auth()->check() && $schools->isNotEmpty())
    @php
        $capabilities = app(\App\Services\SchoolCapabilities::class);
        $officialId = $capabilities->exclusive() ? $capabilities->officialSchoolId() : null;
    @endphp

    @if ($schools->count() === 1)
        <div class="admin-school-context flex min-w-0 items-center gap-2 text-sm font-semibold text-gray-950 dark:text-white">
            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedBuildingOffice2" class="size-5 shrink-0 text-gray-500 dark:text-gray-400" />
            <span class="truncate" title="{{ $currentSchool->name }}">{{ $currentSchool->name }}{{ $currentSchool->id === $officialId ? ' · Oficial' : '' }}</span>
        </div>
    @else
        <form method="POST" action="{{ route('admin.context') }}" class="admin-school-context flex min-w-0 items-center gap-2">
            @csrf
            <label for="school-context" class="sr-only">Escola em operação</label>
            <x-filament::input.wrapper class="min-w-0 flex-1">
                <x-slot name="prefix">
                    <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedBuildingOffice2" class="size-5" />
                </x-slot>
                <x-filament::input.select id="school-context" name="school_id" onchange="this.form.submit()" aria-label="Escola em operação">
                    <option value="">Selecione uma escola</option>
                    @foreach ($schools as $contextSchool)
                        <option value="{{ $contextSchool->id }}" @selected($currentSchool?->id === $contextSchool->id)>{{ $contextSchool->name }}{{ $contextSchool->id === $officialId ? ' · Oficial' : '' }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
            <noscript><x-filament::button type="submit">Selecionar</x-filament::button></noscript>
        </form>
    @endif
@endif
