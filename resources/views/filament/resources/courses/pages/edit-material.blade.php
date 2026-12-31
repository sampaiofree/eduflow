<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6" x-data="{
        sending: false,
        progress: 0,
        message: '',
        view: 'list',
        async sendFiles(selection, replacement = null) {
            if (this.sending) return;
            const files = Array.from(selection);
            if (!files.length) return;
            if (files.length > {{ (int) config('eduflow.image_batch_max_files') }} || (!replacement && files.length + $wire.pages.length > {{ (int) config('eduflow.material_max_pages') }})) {
                this.message = 'Selecione até {{ (int) config('eduflow.image_batch_max_files') }} imagens por lote e respeite o limite de {{ (int) config('eduflow.material_max_pages') }} páginas por apostila.';
                return;
            }
            this.message = '';
            this.sending = true;
            try {
                for (const [index, file] of files.entries()) {
                    this.progress = index + 1;
                    if (file.size <= {{ (int) config('eduflow.image_max_kb') * 1024 }}) {
                        await new Promise(resolve => $wire.upload('pendingImage', file, resolve, resolve, undefined, resolve));
                    }
                    await $wire.stagePage(file.name, replacement, file.size > {{ (int) config('eduflow.image_max_kb') * 1024 }});
                }
                await $wire.finishBatch();
            } catch {
                this.message = 'O envio foi interrompido. Confira as páginas e reenvie os arquivos pendentes.';
            } finally {
                this.sending = false;
            }
        }
    }">
        <p class="text-sm text-gray-600 dark:text-gray-400">{{ $this->getRecord()->title }} · Apostilas</p>

        <fieldset :disabled="sending">{{ $this->form }}</fieldset>

        @if($this->licensedMaterial())
            <p class="text-sm text-gray-600">Apostila licenciada. As atualizações dependem da autorização do produtor.</p>
        @elseif(($data['material_format'] ?? null) === 'images')
            <section aria-labelledby="material-pages-title" class="space-y-4"
                wire:loading.attr="inert" wire:target="sortPage,movePage,movePageToPosition,removePage,keepPage,save">
                <h2 id="material-pages-title" class="text-lg font-semibold">Páginas da apostila</h2>
                <div class="flex flex-wrap items-center gap-3" role="group" aria-label="Visualização das páginas">
                    <x-filament::button type="button" color="gray" size="sm" icon="heroicon-o-list-bullet"
                        x-on:click="view = 'list'" x-bind:aria-pressed="view === 'list'">Lista</x-filament::button>
                    <x-filament::button type="button" color="gray" size="sm" icon="heroicon-o-squares-2x2"
                        x-on:click="view = 'grid'" x-bind:aria-pressed="view === 'grid'">Grade de miniaturas</x-filament::button>
                </div>
                <p class="text-sm text-gray-600 dark:text-gray-400">Arraste pela alça para reorganizar ou informe a posição desejada. A ordem será gravada ao salvar a apostila.</p>
                <p class="text-sm text-gray-600 dark:text-gray-400">Recomendado: 1080 × 1920 px (9:16), em formato vertical. Envie uma imagem por página, com texto legível no celular.</p>
                <p class="text-sm text-gray-600 dark:text-gray-400">Limites: {{ config('eduflow.material_max_dimension') }} px por lado e {{ config('eduflow.material_max_pixels') / 1_000_000 }} megapixels por imagem; até {{ config('eduflow.material_max_pages') }} páginas por apostila.</p>
                @if($this->storageReady())
                    <label class="block rounded-lg border border-dashed border-gray-400 p-4"
                        @dragover.prevent @drop.prevent="if ($event.dataTransfer.files.length) sendFiles($event.dataTransfer.files)">
                        Arraste ou selecione imagens PNG, JPEG ou WebP estático
                        <input type="file" multiple accept=".png,.jpg,.jpeg,.webp" aria-label="Adicionar páginas" class="mt-2 block"
                            @change="sendFiles($event.target.files); $event.target.value = ''" :disabled="sending">
                        <span class="mt-2 block text-sm">Até {{ config('eduflow.image_batch_max_files') }} arquivos por lote e {{ config('eduflow.image_max_kb') / 1024 }} MB por imagem.</span>
                    </label>
                @elseif($this->getRecord()->school->partner_since)
                    <p class="text-sm">O envio de novas páginas está indisponível para esta escola.</p>
                @else
                    <p class="text-sm">{{ \App\Services\SchoolStorage::SETUP_REQUIRED }}</p>
                    <a target="_blank" rel="noopener" class="text-primary-600 underline" href="{{ \App\Filament\Resources\Schools\SchoolResource::getUrl('storage',['record'=>$this->getRecord()->school_id]) }}">Conectar armazenamento</a>
                    <button type="button" wire:click="$refresh">Já conectei, continuar aqui</button>
                @endif
                <p x-show="sending" x-cloak role="status" x-text="'Preparando imagem ' + progress + '…'"></p>
                <p x-show="message" x-cloak role="alert" x-text="message"></p>
                <p class="text-sm" aria-live="polite">{{ count(array_filter($pages, fn ($page) => isset($page['url']))) }} páginas prontas</p>
                <p wire:loading wire:target="sortPage,movePage,movePageToPosition" role="status" class="text-sm">Atualizando a ordem…</p>
                <ol wire:sort="sortPage" class="material-pages grid gap-3"
                    :class="view === 'grid' ? 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4' : 'grid-cols-1'"
                    x-sort:config="{ handle: '[data-page-handle]', filter: (event) => sending || $el.closest('section').inert || !!event.target.closest('[data-page-actions]') }">
                    @foreach($pages as $page)
                        <li wire:key="material-page-{{ $page['key'] }}" wire:sort:item="{{ $page['key'] }}"
                            class="flex min-w-0 gap-3 rounded-lg border border-gray-300 p-3 dark:border-gray-700"
                            :class="view === 'grid' ? 'flex-col' : 'flex-wrap items-center'">
                            <button type="button" wire:sort:handle data-page-handle :disabled="sending"
                                aria-label="Arrastar página {{ $loop->iteration }}" title="Arraste para reorganizar"
                                class="flex min-h-10 cursor-grab touch-none items-center justify-center gap-2 self-start rounded-md px-2 text-gray-500 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-primary-500 active:cursor-grabbing disabled:cursor-wait dark:text-gray-400 dark:hover:bg-gray-800">
                                <x-filament::icon icon="heroicon-o-bars-3" class="size-5" />
                                <span class="text-xs">Arrastar</span>
                            </button>
                            @if(isset($page['url']))
                                <img src="{{ $page['url'] }}" alt="Miniatura da página {{ $loop->iteration }}" loading="lazy" draggable="false" width="54" height="80"
                                    class="rounded-sm object-contain" :class="view === 'grid' ? 'h-56 w-full bg-gray-50 dark:bg-gray-900' : 'h-20 w-14'">
                            @endif
                            <div class="min-w-0 flex-1" :class="view === 'grid' && 'w-full'">
                                <p class="break-all text-sm font-semibold">{{ $loop->iteration }}. {{ $page['original_filename'] }}</p>
                                @if(isset($page['width'], $page['height']))
                                    <p class="text-sm">{{ $page['width'] }} × {{ $page['height'] }} px</p>
                                    @if(abs($page['width'] / $page['height'] - 9 / 16) > 0.08 || $page['width'] < 900 || $page['height'] < 1600)
                                        <p class="text-sm text-amber-700 dark:text-amber-400">Confira a legibilidade no celular. Referência de produção: 1080 × 1920 px.</p>
                                    @endif
                                @endif
                                @if(isset($page['error']))
                                    <p role="alert" class="text-sm text-red-700 dark:text-red-400">{{ $page['error'] }}</p>
                                @endif
                            </div>
                            <fieldset wire:sort:ignore data-page-actions class="flex flex-wrap gap-2" :class="view === 'grid' && 'w-full'" :disabled="sending">
                                <x-filament::button type="button" color="gray" size="sm" :disabled="$loop->first" wire:click="movePage('{{ $page['key'] }}', 'up')">Subir</x-filament::button>
                                <x-filament::button type="button" color="gray" size="sm" :disabled="$loop->last" wire:click="movePage('{{ $page['key'] }}', 'down')">Descer</x-filament::button>
                                @if($this->storageReady())
                                    <span>
                                        <input type="file" accept=".png,.jpg,.jpeg,.webp" hidden
                                            @change="sendFiles($event.target.files, @js($page['key'])); $event.target.value = ''">
                                        <x-filament::button type="button" color="gray" size="sm" x-on:click="$el.previousElementSibling.click()">{{ isset($page['error']) ? 'Reenviar' : 'Substituir' }}</x-filament::button>
                                    </span>
                                @endif
                                @if(isset($page['error'], $page['url']))
                                    <x-filament::button type="button" color="gray" size="sm" wire:click="keepPage('{{ $page['key'] }}')">Manter página anterior</x-filament::button>
                                @endif
                                <x-filament::button type="button" color="danger" size="sm"
                                    wire:click="removePage('{{ $page['key'] }}')" wire:confirm="Remover esta página da sequência?">Remover</x-filament::button>
                                <div class="flex w-full flex-wrap items-center gap-2" x-data>
                                    <label for="page-position-{{ $page['key'] }}" class="text-sm">Mover para a posição</label>
                                    <input id="page-position-{{ $page['key'] }}" x-ref="position" type="text" inputmode="numeric" autocomplete="off"
                                        placeholder="{{ $loop->iteration }}" aria-label="Posição da página {{ $loop->iteration }}"
                                        class="w-20 rounded-lg border-gray-300 bg-white text-sm text-gray-950 dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                                        @keydown.enter.prevent="$wire.movePageToPosition(@js($page['key']), $el.value)">
                                    <x-filament::button type="button" color="gray" size="sm"
                                        x-on:click="$wire.movePageToPosition(@js($page['key']), $refs.position.value)">Mover</x-filament::button>
                                </div>
                            </fieldset>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        @foreach($errors->all() as $message)
            <p class="text-sm text-red-700 dark:text-red-400" role="alert">{{ $message }}</p>
        @endforeach
        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit" x-bind:disabled="sending" wire:loading.attr="disabled" wire:target="save,pendingImage,stagePage,sortPage,movePage,movePageToPosition,removePage,keepPage">Salvar apostila</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="$this->listUrl()">Voltar às apostilas</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
