@if(auth()->check())
<form method="POST" action="{{ route('admin.context') }}" class="admin-school-context flex min-w-0 items-center gap-2">
    @csrf
    <label for="school-context" class="sr-only">Escola em operação</label>
    <x-filament::input.wrapper class="min-w-0 flex-1">
        <x-slot name="prefix">
            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedBuildingOffice2" class="size-5" />
        </x-slot>
        <x-filament::input.select id="school-context" name="school_id" onchange="this.form.submit()" aria-label="Escola em operação">
            <option value="">Selecione uma escola</option>
            @foreach($schools as $contextSchool)
                <option value="{{ $contextSchool->id }}" @selected($currentSchool?->id === $contextSchool->id)>{{ app(\App\Services\SchoolCapabilities::class)->exclusive() && app(\App\Services\SchoolCapabilities::class)->isOfficial($contextSchool) ? $contextSchool->name.' · Oficial' : $contextSchool->name }}</option>
            @endforeach
        </x-filament::input.select>
    </x-filament::input.wrapper>
    <noscript><x-filament::button type="submit">Selecionar</x-filament::button></noscript>
</form>
@endif
