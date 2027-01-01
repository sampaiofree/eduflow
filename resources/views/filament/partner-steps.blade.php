<ol aria-label="Etapas de configuração" class="flex items-start justify-center sm:items-center">
    @foreach(['Sua escola', 'Escolher cursos', 'Configurar vendas (opcional)'] as $label)
        <li @if($step === $loop->iteration) aria-current="step" @endif
            @class([
                'flex min-w-0 flex-1 flex-col items-center gap-2 text-center text-xs font-medium sm:flex-row sm:text-sm',
                'sm:flex-none' => $loop->last,
                'sm:after:mx-3 sm:after:h-px sm:after:flex-1 sm:after:bg-(--admin-border)' => !$loop->last,
                'text-(--admin-muted)' => $step !== $loop->iteration,
                'font-semibold text-blue-700 dark:text-blue-300' => $step === $loop->iteration,
            ])>
            <span aria-hidden="true" @class([
                'grid size-7 shrink-0 place-items-center rounded-full text-sm font-semibold',
                'bg-emerald-100 text-emerald-800 dark:bg-emerald-400/15 dark:text-emerald-300' => $step > $loop->iteration,
                'bg-(--admin-primary) text-white' => $step === $loop->iteration,
                'border border-(--admin-border) bg-(--admin-surface)' => $step < $loop->iteration,
            ])>
                @if($step > $loop->iteration)
                    <x-heroicon-m-check class="size-4" />
                @else
                    {{ $loop->iteration }}
                @endif
            </span>
            {{ $label }}
        </li>
    @endforeach
</ol>
