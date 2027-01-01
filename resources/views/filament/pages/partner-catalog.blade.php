<x-filament-panels::page>
@if($firstCourses && $poll)
    <div wire:key="waiting-for-courses" wire:poll.2s="progress">
        @include('filament.partner-catalog-wait')
    </div>
@else
@if($firstCourses)
    <div wire:key="starting-import" wire:loading wire:target="add">
        @include('filament.partner-catalog-wait')
    </div>
@endif
<div @class(['partner workspace', 'mx-auto w-full max-w-6xl px-4 sm:px-6' => $firstCourses])
    @if($firstCourses) wire:loading.attr="inert" wire:target="add" @endif>
    @unless($firstCourses)
        @include('filament.partner-steps', ['step' => 2])
    @endunless

    @if(!$review)
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                @if($firstCourses)
                    <h1>Quais cursos você quer vender?</h1>
                    <p class="text-(--admin-muted)">Selecione um ou mais cursos sem gastar créditos. Os cursos serão publicados com matrícula manual pelo WhatsApp da escola.</p>
                @else
                    <h2>Quais cursos você quer vender?</h2>
                    <p class="text-(--admin-muted)">Os cursos serão publicados com todos os planos ativos para matrícula manual pelo WhatsApp da escola.</p>
                @endif
            </div>
            <label class="relative sm:w-80 sm:shrink-0">
                <span class="sr-only">Buscar curso pelo nome</span>
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-3 left-3 size-5 text-(--admin-muted)" aria-hidden="true" />
                <input class="pl-10!" id="catalog-search" type="search" placeholder="Buscar curso pelo nome" wire:model.live.debounce.350ms="search">
            </label>
        </div>
    @endif
    @include('filament.partner-support')
    @unless($firstCourses)
    <div class="notice flex flex-wrap items-center justify-between gap-2">
        <p><strong>Adicionar cursos não usa créditos.</strong> Cada curso separado usa 1 crédito por nova matrícula.</p>
        <span class="inline-flex items-center gap-2 font-semibold">
            <x-heroicon-o-circle-stack class="size-5" aria-hidden="true" />
            Saldo da escola · {{ $balance }} {{ $balance === 1 ? 'crédito' : 'créditos' }}
        </span>
    </div>
    @if($welcome)
        <p class="notice flex flex-wrap items-center justify-between gap-x-4">Seus créditos de boas-vindas estão pendentes. <a class="underline" href="{{ \App\Filament\Pages\PartnerCredits::getUrl() }}">{{ $welcome['pending'] ? 'Confirmar contatos' : 'Informar CPF ou CNPJ' }}</a></p>
    @endif
    @endunless
    @if($errors->any())<p role="alert" class="attention">{{ $errors->first() }}</p>@endif
    @if(!$review)
        @if($hiddenSelections->isNotEmpty())
            <details class="group rounded-xl border border-(--admin-border) bg-(--admin-surface) px-4">
                <summary>
                    {{ $hiddenSelections->count() }} {{ $hiddenSelections->count() === 1 ? 'curso selecionado fora desta página' : 'cursos selecionados fora desta página' }}
                    <x-heroicon-m-chevron-down class="size-4 shrink-0 group-open:rotate-180" aria-hidden="true" />
                </summary>
                <ul>
                    @foreach($hiddenSelections as $id => $title)
                        <li wire:key="selected-{{ $id }}" class="flex items-center justify-between gap-3 border-t border-(--admin-border)">
                            {{ $title }}
                            <button class="shrink-0" wire:click="removeSelection({{ $id }})" wire:loading.attr="disabled" aria-label="Desmarcar {{ $title }}">Desmarcar</button>
                        </li>
                    @endforeach
                </ul>
            </details>
        @endif
        @if($offers->total())
            <div id="catalog-results" class="flex scroll-mt-24 flex-wrap items-center justify-between gap-2">
                <p role="status" aria-atomic="true" class="text-sm text-(--admin-muted)">
                    <strong>{{ $offers->total() }} {{ $offers->total() === 1 ? 'curso' : 'cursos' }}</strong>
                    @if($offers->hasPages())
                        · Página {{ $offers->currentPage() }} de {{ $offers->lastPage() }}
                    @endif
                </p>
                @if($offers->hasPages())
                    <nav aria-label="Páginas do catálogo" class="flex gap-2">
                        <button type="button" class="secondary"
                            @if($offers->onFirstPage()) disabled @else wire:click="previousPage" wire:loading.attr="disabled" @endif>
                            <x-heroicon-m-chevron-left class="size-4" aria-hidden="true" /> Anterior
                        </button>
                        <button type="button" class="secondary"
                            @if($offers->hasMorePages()) wire:click="nextPage" wire:loading.attr="disabled" @else disabled @endif>
                            Próxima <x-heroicon-m-chevron-right class="size-4" aria-hidden="true" />
                        </button>
                    </nav>
                @endif
            </div>
        @endif
        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3" @if(collect($materials)->contains('state', 'pending')) wire:poll.10s @endif>
            @forelse($offers as $offer)
                @php($contentCounts = $counts->get($offer->id, collect())->pluck('quantity', 'type'))
                @php($import = $previous->get($offer->id))
                @php($material = $materials[$offer->id])
                @php($selectable = $this->canSelect($offer, $import, $material['available']))
                <article wire:key="offer-{{ $offer->id }}" class="panel flex flex-col p-0 transition-shadow has-checked:ring-2 has-checked:ring-(--admin-focus)">
                    @if(!empty($offer->commercial_template['cover']))
                        <img src="{{ route('partner.cover',$offer->id) }}" alt="" class="aspect-video w-full rounded-t-xl object-cover">
                    @else
                        <div class="overflow-hidden rounded-t-xl">
                            @include('public.cover-design', [
                                'design' => $offer->commercial_template['course']['cover_design'] ?? \App\Services\CourseCover::DEFAULT_DESIGN,
                                'coverTitle' => $offer->sourceCourse->title,
                                'coverSummary' => \App\Services\CourseCover::summary($contentCounts->get('video', 0), $counts->get($offer->id, collect())->sum('modules')),
                            ])
                        </div>
                    @endif
                    <div class="flex-1 space-y-1 p-4">
                        <h3 class="text-base font-semibold">
                            @if($selectable)
                                <label for="offer-{{ $offer->id }}" class="cursor-pointer">{{ $offer->sourceCourse->title }}</label>
                            @else
                                {{ $offer->sourceCourse->title }}
                            @endif
                        </h3>
                        <p class="text-(--admin-muted)">{{ $contentCounts->get('video', 0) }} {{ (int) $contentCounts->get('video') === 1 ? 'aula' : 'aulas' }} · {{ $contentCounts->get('pdf', 0) }} {{ (int) $contentCounts->get('pdf') === 1 ? 'apostila' : 'apostilas' }}</p>
                        @if($selectable && $import?->state === 'failed')
                            <p class="text-amber-800 dark:text-amber-300">Selecione para tentar novamente.</p>
                        @endif
                    </div>
                    <footer class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1 border-t border-(--admin-border) px-4 py-2.5">
                        {{ ($this->viewContentAction)(['id' => $offer->id]) }}
                        @if($import?->state === 'complete')
                            <a class="secondary" href="{{ \App\Filament\Pages\PartnerSalesPage::getUrl(['course'=>$import->course_id]) }}">Abrir curso <x-heroicon-m-arrow-right class="size-4" /></a>
                        @elseif($selectable)
                            <label class="secondary group cursor-pointer has-checked:border-blue-500 has-checked:bg-blue-50 dark:has-checked:bg-blue-400/10">
                                <input type="checkbox" id="offer-{{ $offer->id }}" wire:model.live.number="selection" value="{{ $offer->id }}"
                                    aria-label="Selecionar {{ $offer->sourceCourse->title }}">
                                <span class="group-has-checked:hidden">Selecionar</span>
                                <span class="hidden group-has-checked:inline">Selecionado</span>
                            </label>
                        @elseif(!$import || $import->state === 'failed')
                            @if(!$material['available'] && $material['state'] === 'failed')
                                <span class="badge">Temporariamente indisponível</span>
                            @elseif(!$material['available'])
                                <p class="text-sm text-(--admin-muted)" role="status"><span class="badge">Em preparação</span> A seleção será liberada automaticamente.</p>
                            @else
                                <span class="badge">Em preparação</span>
                            @endif
                        @else
                            <p wire:poll.5s role="status" class="flex items-center gap-2"><x-filament::loading-indicator class="size-4" />Adicionando…</p>
                        @endif
                    </footer>
                </article>
            @empty
                <div class="panel col-span-full space-y-3 text-center">
                    @if(filled($search))
                        <p role="status">Nenhum curso encontrado para “{{ $search }}”. Tente outro nome.</p>
                        <button class="secondary" wire:click="clearSearch" wire:loading.attr="disabled"
                            x-on:click="document.getElementById('catalog-search').focus()">Limpar busca</button>
                    @else
                        <p role="status">Nenhum curso disponível no momento. Volte mais tarde.</p>
                    @endif
                </div>
            @endforelse
        </div>
        @if($offers->hasPages())
            <x-filament::pagination :paginator="$offers"
                x-on:click="if ($event.target.closest('button')) document.getElementById('catalog-results').scrollIntoView()" />
        @endif
        <div @class([
            'panel flex flex-wrap items-center justify-between gap-2 px-3 py-2.5 sm:px-5',
            'sticky z-10 shadow-lg' => $selection,
            'bottom-14' => app()->isLocal(),
            'bottom-[max(1rem,env(safe-area-inset-bottom))]' => !app()->isLocal(),
        ])>
            @unless($firstCourses)
                <a class="text-(--admin-muted)" href="{{ \App\Filament\Pages\PartnerDashboard::getUrl() }}"><x-heroicon-m-arrow-left class="size-4" /><span>Voltar<span class="hidden sm:inline"> ao início</span></span></a>
            @endunless
            <p role="status" aria-atomic="true" class="inline-flex items-center gap-2 font-medium sm:ml-auto sm:mr-3">
                <span class="grid size-7 place-items-center rounded-full bg-blue-50 font-semibold text-blue-700 dark:bg-blue-400/10 dark:text-blue-300">{{ count($selection) }}</span>
                <span class="max-sm:sr-only">{{ count($selection) === 1 ? 'curso selecionado' : 'cursos selecionados' }}</span>
            </p>
            <button class="primary" wire:click="add" wire:loading.attr="disabled" @disabled(!$selection)>
                <x-heroicon-m-plus class="size-5 shrink-0" aria-hidden="true" /> Adicionar à escola
            </button>
        </div>
    @else
        <section class="panel space-y-4" @if($poll) wire:poll.2s="progress" @endif>
            <h2>{{ $poll ? 'Adicionando cursos à escola' : ($failures || $states->contains('failed') ? 'Não foi possível adicionar todos os cursos' : 'Confira os cursos da sua escola') }}</h2>
            @if($poll)
                <p class="text-(--admin-muted)">Quando os cursos estiverem prontos, você voltará ao painel da escola.</p>
            @elseif(!$imports && !$failures)
                <p class="text-(--admin-muted)">Os planos começam ativos com matrícula manual. Você pode mudar para link de checkout ou Pix em Configurar vendas.</p>
            @endif
            @foreach($review as $id=>$item)
                <div wire:key="review-{{ $id }}" class="flex flex-wrap items-center justify-between gap-3 border-b border-(--admin-border) pb-4">
                    <strong class="wrap-anywhere">{{ $item['title'] }}</strong>
                    @if(isset($imports[$id]) && $states->get($imports[$id]) !== 'failed')
                        @if($states->get($imports[$id]) === 'complete')
                            <span role="status" class="badge success"><x-heroicon-m-check class="size-4" />Adicionado</span>
                            @unless($poll)
                                <a class="secondary" href="{{ \App\Filament\Pages\PartnerSalesPage::getUrl(['course' => $courseIds->get($imports[$id])]) }}">Configurar vendas <x-heroicon-m-arrow-right class="size-4" /></a>
                            @endunless
                        @else
                            <span role="status" class="inline-flex items-center gap-2"><x-filament::loading-indicator class="size-4" />Adicionando…</span>
                        @endif
                    @elseif(!$firstCourses && !isset($failures[$id]))
                        <span class="badge success"><x-heroicon-m-check class="size-4" />Curso completo</span>
                    @endif
                    @if($message = $failures[$id] ?? $messages->get($imports[$id] ?? null))
                        <p role="alert" class="attention w-full">{{ $message }}</p>
                    @endif
                </div>
            @endforeach
            <div class="flex flex-col gap-3 sm:flex-row sm:justify-between">
                <button class="secondary" wire:click="backToCatalog"><x-heroicon-m-arrow-left class="size-4" /> Voltar ao catálogo</button>
                @if(!$imports || $failures || $states->contains('failed'))
                    <button class="primary" wire:click="add" wire:loading.attr="disabled"><x-heroicon-m-plus class="size-5 shrink-0" />{{ $imports?'Tentar novamente os que falharam':(count($review)===1?'Adicionar à escola':'Adicionar '.count($review).' cursos') }}</button>
                @endif
            </div>
        </section>
    @endif
</div>
@endif
</x-filament-panels::page>
