<section id="cursos" class="bg-slate-50 py-12 sm:py-16 lg:py-20" aria-labelledby="catalog-title">
    <div class="page-width">
        <div class="mb-8 flex flex-wrap items-end justify-between gap-5">
            <div>
                <p class="eyebrow">Catálogo</p>
                <h2 id="catalog-title">{{ $search !== '' ? 'Resultado da busca' : ($courses->total() === 1 ? 'Conheça nosso curso' : 'Escolha seu curso') }}</h2>
            </div>
            @if($courses->total() > 3 || $search !== '')
                <form role="search" method="GET" action="{{ $canonical }}#cursos" class="flex w-full gap-2 md:max-w-sm">
                    @foreach($attribution as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <label class="relative min-w-0 grow">
                        <span class="sr-only">Buscar pelo nome do curso</span>
                        <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-3.5 left-3.5 size-5 text-slate-500" aria-hidden="true" />
                        <input type="search" name="q" value="{{ $search }}" maxlength="255" placeholder="Nome do curso" class="h-12 w-full rounded-xl border border-slate-300 bg-white pr-3 pl-11 text-base placeholder:text-slate-500">
                    </label>
                    <button type="submit" class="min-h-12 rounded-xl bg-brand px-5 font-bold text-(--brand-foreground) hover:brightness-95">Buscar</button>
                </form>
            @endif
        </div>
        @if($search !== '' && $courses->isNotEmpty())
            <div class="mb-5 flex flex-wrap items-center justify-between gap-x-4">
                <p>{{ $courses->total() }} {{ $courses->total() === 1 ? 'curso encontrado' : 'cursos encontrados' }} para <strong>“{{ $search }}”</strong></p>
                <a class="student-secondary underline underline-offset-4" href="{{ $catalogUrl }}">Ver todos os cursos</a>
            </div>
        @endif
        @if($courses->isNotEmpty())
            <ul @class(['grid gap-6', 'sm:grid-cols-2' => $courses->total() > 1, 'lg:grid-cols-3' => $courses->total() > 2])>
                @foreach($courses as $course)
                    @include('public.school-course', ['single' => $courses->total() === 1])
                @endforeach
            </ul>
            @if($courses->hasPages())
                <nav aria-label="Páginas de cursos" class="mt-8 flex flex-wrap items-center justify-center gap-3 sm:gap-5">
                    @if($courses->previousPageUrl())
                        <a href="{{ $courses->previousPageUrl() }}" rel="prev" class="button-secondary">
                            <x-heroicon-m-chevron-left class="size-4" aria-hidden="true" /> Anterior
                        </a>
                    @endif
                    <span class="text-sm font-medium text-slate-700">Página {{ $courses->currentPage() }} de {{ $courses->lastPage() }}</span>
                    @if($courses->nextPageUrl())
                        <a href="{{ $courses->nextPageUrl() }}" rel="next" class="button-secondary">
                            Próxima <x-heroicon-m-chevron-right class="size-4" aria-hidden="true" />
                        </a>
                    @endif
                </nav>
            @endif
        @else
            <div class="grid justify-items-center gap-3 rounded-2xl border border-slate-200 bg-white px-5 py-12 text-center">
                <x-heroicon-o-book-open class="size-9 text-brand-ink" aria-hidden="true" />
                @if($courses->total())
                    <p class="text-lg font-semibold">Não há cursos nesta página.</p>
                    <a class="button-secondary" href="{{ $courses->url(1) }}">Voltar à primeira página</a>
                @elseif($search !== '')
                    <p class="text-lg font-semibold">Nenhum curso encontrado para “{{ $search }}”.</p>
                    <a class="button-secondary" href="{{ $catalogUrl }}">Ver todos os cursos</a>
                @else
                    <p class="text-lg font-semibold">Nenhum curso disponível no momento.</p>
                @endif
            </div>
        @endif
    </div>
</section>
