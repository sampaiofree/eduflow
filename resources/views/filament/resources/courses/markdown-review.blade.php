<div class="space-y-6">
    <p class="text-sm text-gray-600 dark:text-gray-400">Confira os dados abaixo na nova sequência. Conteúdos transferidos serão adicionados ao final do módulo de destino.</p>
    @foreach ($changes as $change)
        <section class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
            <h3 class="mb-3 font-semibold">{{ $loop->iteration }}. {{ $change['after']['title'] }}</h3>
            <div class="grid gap-4 md:grid-cols-2">
                @foreach (['before' => 'Antes', 'after' => 'Depois'] as $side => $label)
                    <div class="min-w-0 space-y-2">
                        <h4 class="text-sm font-semibold text-gray-500 dark:text-gray-400">{{ $label }}</h4>
                        @foreach (['title' => 'Título', 'module_title' => 'Módulo', 'description' => 'Descrição', 'video_url' => 'URL'] as $field => $fieldLabel)
                            @if (array_key_exists($field, $change[$side]))
                                <div class="text-sm"><span class="font-medium">{{ $fieldLabel }}:</span> <span class="whitespace-pre-wrap break-words">{{ $change[$side][$field] ?? '—' }}</span></div>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
