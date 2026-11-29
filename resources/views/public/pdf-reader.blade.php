<section x-data="pdfReader(@js(['url' => $asset('pdf', $item->id), 'key' => 'reading:v1:'.$school->id.':'.$course->id.':'.$item->id.':'.$item->file_version]))" @keydown.escape.window="if(fullscreen) toggleFullscreen()" class="pdf-reader" :class="fullscreen && 'is-fullscreen'" x-ref="reader" aria-labelledby="pdf-title">
    <div class="pdf-toolbar">
        <div class="mb-4">
            <p class="eyebrow">Apostila gratuita</p>
            <h1 id="pdf-title" class="text-lg font-bold">{{ $item->title }}</h1>
        </div>
        <div class="flex items-center justify-between gap-1 overflow-x-auto sm:gap-3">
            <div class="flex shrink-0 items-center gap-1 sm:gap-2"><button @click="go(page-1)" :disabled="page<=1 || loading" class="icon-button" aria-label="Página anterior"><i data-lucide="chevron-left"></i></button><label class="whitespace-nowrap text-xs text-slate-500"><span class="sr-only sm:not-sr-only">Página</span> <input type="number" min="1" :max="total || 1" :value="page" @change="go(Number($event.target.value))" class="page-number" aria-label="Número da página"> / <span x-text="total || '—'"></span></label><button @click="go(page+1)" :disabled="page>=total || loading" class="icon-button" aria-label="Próxima página"><i data-lucide="chevron-right"></i></button></div>
            <div class="flex shrink-0 items-center gap-1"><button @click="changeZoom(-0.25)" class="icon-button" aria-label="Diminuir zoom"><i data-lucide="minus"></i></button><span class="w-10 text-center text-xs font-semibold" x-text="Math.round(zoom*100)+'%'"></span><button @click="changeZoom(0.25)" class="icon-button" aria-label="Aumentar zoom"><i data-lucide="plus"></i></button><button @click="toggleFullscreen()" class="icon-button" :aria-label="fullscreen ? 'Sair da tela cheia' : 'Ler em tela cheia'"><span x-show="!fullscreen"><i data-lucide="maximize"></i></span><span x-show="fullscreen" x-cloak><i data-lucide="minimize"></i></span></button></div>
        </div>
    </div>
    <div class="pdf-stage" x-ref="stage" :aria-busy="loading">
        <p x-show="loading && !error" class="p-8 text-center text-sm text-slate-600" role="status">Preparando a leitura…</p>
        <div x-show="error" x-cloak class="empty-state">
            <i data-lucide="file-text"></i>
            <h2>Apostila temporariamente indisponível</h2>
            <button type="button" class="button-secondary mt-4" @click="retry()">Tentar novamente</button>
        </div>
        <canvas x-ref="canvas" x-show="!error" aria-label="Página da apostila"></canvas>
    </div>
    <p class="mt-3 text-xs text-slate-500">A última página fica salva somente neste navegador.</p>
    <noscript><p class="mt-4">Ative o JavaScript para usar o leitor.</p></noscript>
</section>
