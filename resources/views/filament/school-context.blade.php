@if(auth()->check())
<form method="POST" action="{{ route('admin.context') }}" class="flex items-center gap-2 px-2">
    @csrf
    <label for="school-context" class="sr-only">Escola em operação</label>
    <select id="school-context" name="school_id" onchange="this.form.submit()" class="max-w-40 rounded-lg border-gray-300 bg-white text-sm text-gray-900 sm:max-w-64 dark:border-gray-700 dark:bg-gray-900 dark:text-white" aria-label="Escola em operação">
        <option value="">Selecione uma escola</option>
        @foreach($schools as $contextSchool)
            <option value="{{ $contextSchool->id }}" @selected($currentSchool?->id === $contextSchool->id)>{{ $contextSchool->name }}</option>
        @endforeach
    </select>
    <noscript><button type="submit">Selecionar</button></noscript>
</form>
@endif
