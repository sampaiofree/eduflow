@php($editingLogo = $editingLogo ?? false)
<span class="inline-flex max-w-full items-center gap-2.5 align-middle">
    <span class="school-logo-mark grid size-10 shrink-0 place-items-center rounded-xl text-white shadow-sm ring-1 ring-white/30"
        aria-hidden="true" data-palette="{{ $school?->logo_design['palette'] ?? \App\Services\SchoolLogo::DEFAULT_DESIGN['palette'] }}"
        @if($editingLogo) x-bind:data-palette="selected.palette" @endif>
        @if($editingLogo)
            @foreach(\App\Services\CourseCover::ICONS as $key => $label)
                <x-dynamic-component :component="'heroicon-o-'.$key" class="size-6" x-show="selected.icon === '{{ $key }}'" x-cloak />
            @endforeach
        @else
            <x-dynamic-component :component="'heroicon-o-'.$school->logo_design['icon']" class="size-6" />
        @endif
    </span>
    <span class="min-w-0 text-left text-lg leading-tight font-extrabold tracking-tight whitespace-normal wrap-anywhere"
        @if($editingLogo) x-text="schoolName" @endif>{{ $school?->name ?? 'Nome da escola' }}</span>
</span>
