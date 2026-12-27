@php($visual = $item->material_format === 'images')
<section x-data="{{ $visual ? 'imageReader' : 'pdfReader' }}(@js($materialReader))"
    class="material-reader mx-auto max-w-4xl" x-ref="reader" aria-labelledby="material-title" @keydown.escape.window="fullscreen && toggleFullscreen()"
    data-material-reader="{{ $visual ? 'images' : 'pdf' }}" @unless($preview) data-bar-url="{{ $url('apostilas', $item->id, ['fragmento' => 'barra']) }}" @endunless>
    @if($catalogPreview ?? false)
        <h1 id="material-title" class="sr-only">{{ $item->title }}</h1>
    @else
        <header class="material-header">
            <a href="{{ $url('apostilas') }}" class="icon-button" aria-label="Voltar às apostilas" title="Voltar às apostilas"><i data-lucide="arrow-left"></i></a>
            <h1 id="material-title" class="min-w-0 flex-1 truncate text-sm leading-tight font-semibold md:text-lg md:font-bold" title="{{ $item->title }}">{{ $item->title }}</h1>
            <button type="button" x-ref="fullscreenButton" @click="toggleFullscreen()" :disabled="!pageReady && !fullscreen" :aria-pressed="fullscreen"
                :aria-label="fullscreen ? 'Sair da tela cheia' : 'Tela cheia'" class="icon-button">
                <i x-show="!fullscreen" data-lucide="maximize" aria-hidden="true"></i>
                <i x-show="fullscreen" x-cloak data-lucide="minimize" aria-hidden="true"></i>
            </button>
        </header>
    @endif
    <div class="h-1 shrink-0 bg-slate-200" role="progressbar" aria-label="Posição na apostila" :aria-valuemax="total || 1" :aria-valuenow="total ? page : 0">
        <div class="h-full bg-brand" :style="{ width: (total ? page / total * 100 : 0) + '%' }"></div>
    </div>
    <div id="material-stage" class="material-stage {{ $visual ? 'image-stage' : 'pdf-stage' }}" x-ref="stage" :aria-busy="loading" @if($visual) :class="zoom > 1 && 'is-zoomed'" @endif
        tabindex="0" role="region" aria-label="Área de leitura da apostila">
        <div x-show="loading && !error" class="flex flex-col items-center gap-4 p-8 text-center text-sm text-slate-600" role="status"><span aria-hidden="true" class="size-12 rounded-full border-4 border-slate-200 border-t-brand motion-safe:animate-spin"></span><span x-text="loadingStage === 'decode' ? 'Preparando a página…' : 'Preparando a leitura…'"></span></div>
        <div x-show="error" x-cloak class="empty-state">
            <i data-lucide="file-text"></i>
            <h2>Apostila temporariamente indisponível</h2>
            <div class="mt-2 flex flex-wrap items-center justify-center gap-2">
                <button type="button" class="button-secondary px-3" @click="retry()">Tentar novamente</button>
                @unless($catalogPreview ?? false)
                    <a class="button-secondary px-3" href="{{ $url('apostilas') }}">Voltar às apostilas</a>
                    @include('public.support-link')
                @endunless
            </div>
        </div>
        <div class="material-sheet" x-ref="sheet" x-show="pageReady" x-cloak>
            @if($visual)
                <img x-ref="image" :alt="'Página ' + page + ' da apostila'" draggable="false">
            @else
                <canvas x-ref="canvas" role="img" :aria-label="'Página ' + page + ' da apostila'"></canvas>
            @endif
        </div>
    </div>
    <div class="material-controls" role="group" aria-label="Navegar pelas páginas">
        <button type="button" @click="go(page - 1)" :aria-disabled="!total || page <= 1" class="icon-button material-page-button" aria-label="Página anterior" title="Anterior"><i data-lucide="chevron-left"></i></button>
        <div class="flex min-w-0 items-center gap-1 whitespace-nowrap text-sm font-semibold text-slate-600 tabular-nums md:font-normal">
            @if($visual)
                <span role="status" x-text="total ? page + ' de ' + total : '—'"></span>
            @else
                <input type="text" inputmode="numeric" autocomplete="off" :disabled="!total || error" :value="page"
                    @blur="commitPage($el)" @keydown.enter.prevent="$el.blur()" class="page-number" aria-label="Número da página" aria-describedby="material-page-total">
                <span aria-hidden="true">de</span>
                <span id="material-page-total"><span class="sr-only">Total de páginas</span> <span x-text="total || '—'"></span></span>
                <p class="sr-only" aria-live="polite" x-text="pageReady ? ('Página ' + page + ' de ' + total) : ''"></p>
            @endif
        </div>
        @if($catalogPreview ?? false)
            <div class="flex items-center gap-1">
                <button type="button" class="icon-button" @click="changeZoom(-0.25)" :disabled="!pageReady || zoom <= minZoom" aria-label="Diminuir zoom">
                    <x-heroicon-o-minus />
                </button>
                <span class="hidden w-12 text-center text-sm tabular-nums sm:block" x-text="pageReady ? Math.round(zoom * 100) + '%' : ''"></span>
                <button type="button" class="icon-button" @click="changeZoom(0.25)" :disabled="!pageReady || zoom >= maxZoom" aria-label="Aumentar zoom">
                    <x-heroicon-o-plus />
                </button>
            </div>
        @endif
        <button type="button" @click="go(page + 1)" :aria-disabled="!total || page >= total" class="icon-button material-page-button" aria-label="Próxima página" title="Próxima"><i data-lucide="chevron-right"></i></button>
    </div>
    <noscript><p class="mt-4">Ative o JavaScript para usar o leitor.</p></noscript>
</section>
