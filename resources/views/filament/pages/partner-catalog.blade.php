<x-filament-panels::page>
<div class="partner workspace">
    @include('filament.partner-steps', ['step' => 2])

    @if(!$review)
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <h2>Quais cursos você quer vender?</h2>
            <label class="relative sm:w-80">
                <span class="sr-only">Buscar curso pelo nome</span>
                <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-3 left-3 size-5 text-(--admin-muted)" aria-hidden="true" />
                <input class="pl-10" type="search" placeholder="Buscar curso pelo nome" wire:model.live.debounce.350ms="search">
            </label>
        </div>
    @endif
    <div class="notice flex flex-wrap items-center justify-between gap-2">
        <p><strong>Adicionar cursos não usa créditos.</strong> Cada curso separado usa 1 crédito por nova matrícula.</p>
        <span class="inline-flex items-center gap-2 font-semibold">
            <x-heroicon-o-circle-stack class="size-5" aria-hidden="true" />
            Saldo da escola · {{ $balance }} {{ $balance === 1 ? 'crédito' : 'créditos' }}
        </span>
    </div>
    @if($welcome)
        <p class="notice flex flex-wrap items-center justify-between gap-x-4">Seus créditos de boas-vindas estão pendentes. <a class="underline" href="{{ \App\Filament\Pages\PartnerCredits::getUrl() }}">Informar CPF ou CNPJ</a></p>
    @endif
    @if($errors->any())<p role="alert" class="attention">{{ $errors->first() }}</p>@endif
    @if(!$review)
        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
            @forelse($offers as $offer)
                @php($contentCounts = $counts->get($offer->id, collect())->pluck('quantity', 'type'))
                @php($import = $previous->get($offer->id))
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
                            @if(!$import || $import->state === 'failed')
                                <label for="offer-{{ $offer->id }}" class="cursor-pointer">{{ $offer->sourceCourse->title }}</label>
                            @else
                                {{ $offer->sourceCourse->title }}
                            @endif
                        </h3>
                        <p class="text-(--admin-muted)">{{ $contentCounts->get('video', 0) }} {{ (int) $contentCounts->get('video') === 1 ? 'aula' : 'aulas' }} · {{ $contentCounts->get('pdf', 0) }} {{ (int) $contentCounts->get('pdf') === 1 ? 'apostila' : 'apostilas' }}</p>
                        @if($import?->state === 'failed')
                            <p wire:poll.5s class="text-amber-800 dark:text-amber-300">Selecione para tentar novamente.</p>
                        @endif
                    </div>
                    <footer class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1 border-t border-(--admin-border) px-4 py-2.5">
                        {{ ($this->viewContentAction)(['id' => $offer->id]) }}
                        @if($import?->state === 'complete')
                            <a class="secondary" href="{{ \App\Filament\Pages\PartnerSalesPage::getUrl(['course'=>$import->course_id]) }}">Abrir curso <x-heroicon-m-arrow-right class="size-4" /></a>
                        @elseif(!$import || $import->state === 'failed')
                            <label class="secondary group cursor-pointer has-checked:border-blue-500 has-checked:bg-blue-50 dark:has-checked:bg-blue-400/10">
                                <input type="checkbox" id="offer-{{ $offer->id }}" wire:model.live="selection" value="{{ $offer->id }}">
                                <span class="group-has-checked:hidden">Selecionar</span>
                                <span class="hidden group-has-checked:inline">Selecionado</span>
                            </label>
                        @else
                            <p wire:poll.5s role="status" class="flex items-center gap-2"><x-filament::loading-indicator class="size-4" />Adicionando…</p>
                        @endif
                    </footer>
                </article>
            @empty
                <p class="panel col-span-full text-center">Nenhum curso disponível. Tente outra busca ou volte mais tarde.</p>
            @endforelse
        </div>
        {{ $offers->links() }}
        <div @class([
            'panel flex flex-wrap items-center justify-between gap-2 px-3 py-2.5 sm:px-5',
            'sticky z-10 shadow-lg' => $selection,
            'bottom-14' => app()->isLocal(),
            'bottom-[max(1rem,env(safe-area-inset-bottom))]' => !app()->isLocal(),
        ])>
            <a class="text-(--admin-muted)" href="{{ \App\Filament\Pages\PartnerDashboard::getUrl() }}"><x-heroicon-m-arrow-left class="size-4" /><span>Voltar<span class="hidden sm:inline"> ao início</span></span></a>
            <p aria-live="polite" class="inline-flex items-center gap-2 font-medium sm:ml-auto sm:mr-3">
                <span class="grid size-7 place-items-center rounded-full bg-blue-50 font-semibold text-blue-700 dark:bg-blue-400/10 dark:text-blue-300">{{ count($selection) }}</span>
                <span class="max-sm:sr-only">{{ count($selection) === 1 ? 'selecionado' : 'selecionados' }}</span>
            </p>
            <button class="primary" wire:click="reviewSelection" wire:loading.attr="disabled" @disabled(!$selection)>Continuar <x-heroicon-m-arrow-right class="size-4" /></button>
        </div>
    @else
        <section class="panel space-y-4" @if($imports && !$failures && !$states->contains('failed')) wire:poll.2s="progress" @endif>
            <h2>Confira os cursos da sua escola</h2>
            @foreach($review as $id=>$item)
                <div wire:key="review-{{ $id }}" class="flex flex-wrap items-center justify-between gap-3 border-b border-(--admin-border) pb-4">
                    <strong class="wrap-anywhere">{{ $item['title'] }}</strong>
                    @if(isset($imports[$id]) && $states->get($imports[$id]) !== 'failed')
                        @if($states->get($imports[$id]) === 'complete')
                            <span role="status" class="badge success"><x-heroicon-m-check class="size-4" />Adicionado</span>
                        @else
                            <span role="status" class="inline-flex items-center gap-2"><x-filament::loading-indicator class="size-4" />Adicionando…</span>
                        @endif
                    @elseif($item['template'])
                        <label class="w-full sm:max-w-sm">
                            <span class="sr-only">Formato de {{ $item['title'] }}</span>
                            <select wire:model="formats.{{ $id }}">
                                <option value="template">Curso pronto para venda (recomendado)</option>
                                <option value="content">Somente conteúdo</option>
                            </select>
                            <small class="text-(--admin-muted)">O curso pronto inclui a apresentação e os planos. Você configura o pagamento antes de publicar.</small>
                        </label>
                    @else
                        <span class="text-(--admin-muted)">Somente conteúdo · Crie os planos quando quiser.</span>
                    @endif
                    @if(isset($failures[$id]) || (isset($imports[$id]) && $states->get($imports[$id])==='failed'))<p role="alert" class="attention w-full">{{ $failures[$id]??'Não foi possível adicionar este curso. Confira a oferta e tente novamente.' }}</p>@endif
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
    @if(\App\Filament\Pages\MyLicenses::canAccess())
        <a class="text-(--admin-muted) hover:underline" href="{{ \App\Filament\Pages\MyLicenses::getUrl() }}"><x-heroicon-o-adjustments-horizontal class="size-5 shrink-0" />Opções avançadas · selecionar conteúdos ou montar combo</a>
    @endif
</div>
</x-filament-panels::page>
