<div @if ($pending) wire:poll.5s @endif class="flex flex-col gap-4">
    <div>
        <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $enrollment->lead->name }}</p>
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $enrollment->course->title }} · {{ $enrollment->plan->name }}</p>
    </div>

    <dl class="divide-y divide-gray-200 dark:divide-gray-700" role="status" aria-live="polite">
        @foreach ($results as $result)
            <div class="flex flex-wrap items-center justify-between gap-2 py-3">
                <dt class="text-sm font-medium text-gray-950 dark:text-white">{{ $result['label'] }}</dt>
                <dd><x-filament::badge :color="$result['color']">{{ $result['message'] }}</x-filament::badge></dd>
            </div>
        @endforeach
    </dl>

    <p class="text-xs text-gray-500 dark:text-gray-400">A aceitação pelo provedor não confirma o recebimento pelo aluno.</p>
</div>
