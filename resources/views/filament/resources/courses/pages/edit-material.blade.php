<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6" x-data="{
        sending: false,
        progress: 0,
        message: '',
        dragged: null,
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

        @if(($data['material_format'] ?? null) === 'images' && ($data['access_level'] ?? null) !== 'paid')
            <section aria-labelledby="material-pages-title" class="space-y-4">
                <h2 id="material-pages-title" class="text-lg font-semibold">Páginas da apostila</h2>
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
                @else
                    <p class="text-sm">{{ \App\Services\SchoolStorage::SETUP_REQUIRED }}</p>
                @endif
                <p x-show="sending" x-cloak role="status" x-text="'Preparando imagem ' + progress + '…'"></p>
                <p x-show="message" x-cloak role="alert" x-text="message"></p>
                <p class="text-sm" aria-live="polite">{{ count(array_filter($pages, fn ($page) => isset($page['url']))) }} páginas prontas</p>
                <ol class="space-y-3">
                    @foreach($pages as $page)
                        <li wire:key="material-page-{{ $page['key'] }}" class="flex flex-wrap items-center gap-3 rounded-lg border border-gray-300 p-3 dark:border-gray-700"
                            :draggable="!sending" @dragstart="dragged = @js($page['key']); $event.dataTransfer.setData('text/plain', dragged)"
                            @dragend="dragged = null" @dragover.prevent
                            @drop.prevent="if (dragged && !sending) { $wire.movePage(dragged, @js($page['key'])); dragged = null }">
                            @if(isset($page['url']))
                                <img src="{{ $page['url'] }}" alt="" loading="lazy" width="54" height="80" class="rounded-sm object-contain">
                            @endif
                            <div class="min-w-0 flex-1">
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
                            <fieldset class="flex flex-wrap gap-2" :disabled="sending">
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
            <x-filament::button type="submit" x-bind:disabled="sending" wire:loading.attr="disabled" wire:target="save,pendingImage,stagePage">Salvar apostila</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="$this->listUrl()">Voltar às apostilas</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
