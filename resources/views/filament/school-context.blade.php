@if ($mode)
    <form method="POST" action="{{ route('admin.context') }}" @class(['admin-view-switch me-auto flex min-w-0 flex-1 items-center md:gap-4', 'gap-2' => $mode === 'support', 'max-md:flex-col max-md:items-start' => $mode !== 'support']) aria-label="Visualização do painel">
        @csrf
        <input type="hidden" name="school_id" value="{{ $officialId }}">
        @if ($mode === 'support')
            <span class="min-w-0 text-xs font-semibold text-amber-800 dark:text-amber-300">
                Suporte <span class="block truncate sm:inline" title="{{ $currentSchool?->name }}">{{ $currentSchool?->name ?? 'Escola indisponível' }}</span>
            </span>
            <button type="submit" name="mode" value="platform" class="shrink-0 rounded-lg border border-(--admin-border) px-2 py-2 text-xs font-semibold text-primary-600 dark:text-primary-400" aria-label="Voltar à plataforma"><span class="hidden sm:inline">Voltar à plataforma</span><span class="sm:hidden">Voltar</span></button>
        @else
            <div class="flex rounded-lg bg-gray-100 p-1 dark:bg-white/10">
                @foreach (['platform' => 'Plataforma', 'school' => 'Minha escola'] as $value => $label)
                    <button type="submit" name="mode" value="{{ $value }}" @disabled($value === $mode)
                        aria-pressed="{{ $mode === $value ? 'true' : 'false' }}"
                        @class(['min-h-9 rounded-md px-1.5 md:min-h-10 text-xs font-semibold leading-tight sm:px-3 sm:text-sm', 'bg-white text-primary-700 shadow-xs dark:bg-gray-700 dark:text-primary-300' => $mode === $value, 'cursor-pointer text-gray-600 hover:text-primary-600 dark:text-gray-300' => $mode !== $value])>{{ $label }}</button>
                @endforeach
            </div>
            <span class="max-w-full truncate text-xs font-medium text-(--admin-muted) md:text-sm">{{ $currentSchool->name }} · Oficial</span>
        @endif
    </form>
@elseif (auth()->check() && $schools->isNotEmpty())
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
