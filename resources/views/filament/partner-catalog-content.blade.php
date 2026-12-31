<div class="catalog-content space-y-6 wrap-anywhere" x-data="{ previewUrl: '', previewTitle: '' }">
    <div class="space-y-1">
        <h3 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $title }}</h3>
        @if($contents->isNotEmpty())
            <p class="text-sm text-gray-600 dark:text-gray-300">Abra uma aula ou apostila para conferir o conteúdo. A prévia não usa créditos.</p>
        @endif
    </div>
    @foreach(['video' => 'Aulas', 'pdf' => 'Apostilas'] as $listType => $label)
        @php($total = $contents->where('type', $listType)->count())
        @if($total)
            <section class="space-y-3">
                <h4 class="flex items-center gap-2 font-semibold text-gray-950 dark:text-white">
                    {{ $label }} <x-filament::badge color="gray">{{ $total }}</x-filament::badge>
                </h4>
                @include('public.content-list', ['currentItem' => null, 'rowView' => 'filament.partner-catalog-row'])
            </section>
        @endif
    @endforeach
    @if($contents->isEmpty())
        <p role="status">Nenhuma aula ou apostila disponível no momento.</p>
    @endif
    <x-filament::modal id="catalog-preview" width="screen" teleport="body" aria-labelledby="catalog-preview-title"
        class="catalog-preview-modal" :close-by-clicking-away="false">
        <header class="flex shrink-0 items-center gap-3 border-b border-gray-200 px-3 py-2 sm:px-6 dark:border-gray-700">
            <button type="button" x-on:click="close()" aria-label="Voltar à lista de conteúdos"
                class="flex min-h-11 min-w-11 shrink-0 cursor-pointer items-center justify-center gap-2 rounded-lg text-sm font-semibold text-blue-700 hover:bg-blue-50 sm:px-3 dark:text-blue-300 dark:hover:bg-white/5">
                <x-heroicon-o-arrow-left class="size-5" aria-hidden="true" />
                <span class="hidden sm:inline">Voltar à lista</span>
            </button>
            <h2 id="catalog-preview-title" x-text="previewTitle" x-bind:title="previewTitle"
                class="min-w-0 flex-1 truncate font-semibold text-gray-950 dark:text-white"></h2>
            <x-filament::icon-button icon="heroicon-o-x-mark" color="gray" label="Fechar prévia" x-on:click="close()" />
        </header>
        <template x-if="isOpen">
            <div class="relative min-h-0 flex-1" x-data="{
                loading: true,
                failed: false,
                onFrameLoad(frame) {
                    const page = frame.contentDocument
                    this.loading = false
                    if (!page?.querySelector('[data-catalog-preview]')) {
                        this.failed = true
                        return
                    }
                    page.addEventListener('keydown', event => {
                        if (event.key === 'Escape' && !page.fullscreenElement) {
                            this.$dispatch('close-modal', { id: 'catalog-preview' })
                        }
                    })
                }
            }">
                <div x-show="loading" role="status" class="grid h-full place-content-center text-sm text-gray-500 dark:text-gray-400">
                    Carregando conteúdo…
                </div>
                <template x-if="!failed">
                    <iframe x-bind:src="previewUrl" x-bind:title="previewTitle" allowfullscreen
                        class="absolute inset-0 size-full border-0" x-on:load="onFrameLoad($el)"></iframe>
                </template>
                <div x-show="failed" class="grid h-full place-content-center justify-items-center gap-4 p-6 text-center">
                    <p role="alert">Não foi possível abrir a prévia deste conteúdo.</p>
                    <x-filament::button x-on:click="loading = true; failed = false">Tentar novamente</x-filament::button>
                </div>
            </div>
        </template>
    </x-filament::modal>
</div>
