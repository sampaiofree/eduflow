<section role="status" aria-atomic="true" class="fixed inset-0 z-50 grid place-items-center overflow-y-auto bg-(--admin-background) px-6 py-12 text-center">
    <div class="flex max-w-md flex-col items-center gap-4">
        <div aria-hidden="true" class="relative mb-3 grid size-24 place-items-center rounded-full bg-(--admin-surface) text-blue-700 dark:text-blue-300">
            <div class="absolute inset-0 rounded-full border-4 border-blue-100 border-t-current motion-safe:animate-spin dark:border-blue-400/15 dark:border-t-current"></div>
            <x-heroicon-o-academic-cap class="size-12" />
        </div>
        <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">Estamos construindo sua escola</h1>
        <p class="text-base text-(--admin-muted)">Aguarde enquanto vinculamos as aulas, as apostilas e os planos à sua escola.</p>
        @if(count($review) > 1)
            <p class="font-semibold text-blue-700 dark:text-blue-300">Cursos adicionados · {{ $completed }} de {{ count($review) }}</p>
            <progress class="h-2 w-full max-w-xs rounded-full accent-blue-600" aria-label="Cursos adicionados" max="{{ count($review) }}" value="{{ $completed }}"></progress>
        @endif
        <p class="text-(--admin-muted)">Quando tudo estiver pronto, o painel da escola abrirá automaticamente.</p>
        <p class="rounded-xl bg-(--admin-primary-soft) px-4 py-3 text-sm text-blue-950 dark:bg-blue-400/10 dark:text-blue-100">Os planos começam com matrícula manual pelo WhatsApp da escola. Você pode adicionar um link de checkout ou Pix depois.</p>
    </div>
</section>
