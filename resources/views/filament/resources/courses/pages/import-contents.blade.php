<x-filament-panels::page>
    <div>
        <x-filament::button color="gray" type="button" wire:click="downloadInstructions" wire:loading.attr="disabled" wire:target="downloadInstructions">Instruções para IA</x-filament::button>
        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">Baixe um arquivo .md com instruções e exemplos para a IA organizar sua lista.</p>
    </div>
    @if($type === 'pdf' && $source === 'files')
        <label class="block text-sm font-medium">Nível dos PDFs
            <select wire:model="accessLevel" class="block rounded-lg border-gray-400 dark:bg-gray-900">
                <option value="public">Público</option>
                <option value="registered">Após cadastro</option>
            </select>
        </label>
    @endif
    <div class="space-y-6">
        <p class="text-sm text-gray-600 dark:text-gray-400">{{ $this->getRecord()->title }} · {{ $type === 'pdf' ? 'Apostilas' : 'Videoaulas' }}</p>
        @if(!$analysed)
        @foreach($fileErrors as $message)
            <p class="rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $message }}</p>
        @endforeach
            <form wire:submit="analyse" class="space-y-5" x-data="{
                sending: false, progress: 0, uploadErrors: [], nextIndex: {{ $nextUploadIndex }},
                async uploadFiles(selected) {
                    if (this.sending) return;
                    const files = Array.from(selected);
                    this.uploadErrors = [];
                    if (files.length + Object.values($wire.uploads || {}).filter(Boolean).length > {{ config('eduflow.batch_max_files') }}) {
                        this.uploadErrors.push('Selecione até {{ config('eduflow.batch_max_files') }} arquivos no total.');
                        return;
                    }
                    this.sending = true;
                    for (const file of files) {
                        if (file.size > {{ config('eduflow.pdf_max_kb') * 1024 }}) {
                            this.uploadErrors.push(file.name + ': ultrapassa {{ config('eduflow.pdf_max_kb') / 1024 }} MB.');
                            continue;
                        }
                        const index = this.nextIndex++;
                        await new Promise(resolve => $wire.upload('uploads.' + index, file,
                            () => resolve(),
                            () => { this.uploadErrors.push(file.name + ': falha no envio. Selecione novamente este arquivo para tentar outra vez.'); resolve(); },
                            event => { this.progress = event.detail.progress; }
                        ));
                    }
                    this.sending = false;
                }
            }">
                @if($type === 'pdf')
                    <label class="block">Como deseja importar?
                        <select wire:model.live="source" class="mt-2 block w-full rounded-lg border-gray-300 bg-white text-gray-950 dark:bg-gray-900 dark:text-white"><option value="text">Lista de títulos premium</option></select>
                    </label>
                @endif
                @if($type === 'pdf' && !$storageReady && !$this->getRecord()->school->partner_since)
                    <p class="text-sm">{{ \App\Services\SchoolStorage::SETUP_REQUIRED }}</p>
                @endif
                @error('storage')<p role="alert" class="text-sm text-red-600">{{ $message }}</p>@enderror
                @if($source === 'text')
                    <label class="block" for="import-text">Um título por linha. Use # para iniciar um módulo.</label>
                    <p class="text-sm text-gray-600 dark:text-gray-400">Para adicionar uma descrição opcional, escreva Descrição: na linha abaixo do título, seguida do texto.</p>
                    @if($type === 'video')
                        <p class="text-sm text-gray-600 dark:text-gray-400">Para incluir um vídeo, use Título | URL do YouTube ou Vimeo. Linhas sem URL serão títulos premium.</p>
                    @endif
                    <textarea id="import-text" wire:model="text" rows="14" placeholder="{{ $type === 'video' ? "Apresentação\n# Fundamentos\nPrimeira aula | https://youtu.be/dQw4w9WgXcQ\nDescrição: Conheça os conceitos básicos deste módulo.\nSegunda aula" : "Apresentação\n# Fundamentos\nPrimeira apostila\nDescrição: Material de apoio para revisar os conceitos.\nSegunda apostila" }}" class="block w-full rounded-xl border-gray-300 bg-white text-gray-950 dark:bg-gray-900 dark:text-white"></textarea>
                    @error('text')<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                @else
                    <label class="block">Módulo de destino (opcional)
                        <input wire:model="moduleTitle" list="existing-modules" class="mt-2 block w-full rounded-lg border-gray-300 bg-white text-gray-950 dark:bg-gray-900 dark:text-white" placeholder="Sem módulo">
                    </label>
                    <datalist id="existing-modules">@foreach($availableModules as $module)<option value="{{ $module->title }}">@endforeach</datalist>
                    <label class="block">Até {{ config('eduflow.batch_max_files') }} PDFs, até {{ config('eduflow.pdf_max_kb') / 1024 }} MB cada.
                        <input type="file" multiple accept="application/pdf,.pdf" class="mt-3 block w-full" aria-label="Arquivos PDF" @change="uploadFiles($event.target.files); $event.target.value = ''" :disabled="sending">
                        <span class="mt-2 block text-sm" x-show="sending" x-cloak role="status">Enviando arquivo: <span x-text="progress"></span>%</span>
                        <span class="mt-2 block text-sm">{{ count($uploads) }} PDF(s) enviados. Você pode adicionar mais arquivos.</span>
                    </label>
                    @foreach($uploadedNames as $uploadIndex => $uploadName)
                        <div wire:key="uploaded-file-{{ $uploadIndex }}" class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 px-3 py-2 text-sm dark:border-gray-700">
                            <span>{{ $uploadName }}</span><x-filament::button color="gray" type="button" x-bind:disabled="sending" wire:click="removeFile({{ (int) $uploadIndex }})">Remover</x-filament::button>
                        </div>
                    @endforeach
                    <template x-for="message in uploadErrors" :key="message"><p class="text-sm text-red-600" role="alert" x-text="message"></p></template>
                    @error('uploads')<p class="text-red-600" role="alert">{{ $message }}</p>@enderror
                    @error('uploads.*')<p class="text-red-600" role="alert">{{ $message }}</p>@enderror
                @endif
                <x-filament::button type="submit" x-bind:disabled="sending" wire:loading.attr="disabled" wire:target="analyse,uploads">Analisar e revisar</x-filament::button>
            </form>
        @else
            <h2 class="text-lg font-semibold">Revise {{ count($rows) }} conteúdos antes de confirmar</h2>
            <p class="text-sm">{{ $source === 'files' ? 'Os PDFs serão gratuitos.' : ($type === 'video' ? 'Escolha o acesso de cada aula com URL: Público ou Após cadastro. Linhas sem URL serão títulos premium.' : 'Os títulos serão premium, sem arquivos.') }} Todos começam em rascunho. Módulos existentes de mesmo nome serão reutilizados.</p>
            @foreach($fileErrors as $message)<p class="rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $message }}</p>@endforeach
            @foreach($warnings as $warning)<p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ $warning }}</p>@endforeach
            <form wire:submit="confirm" class="space-y-5">
                @foreach($rows as $index => $row)
                    <div wire:key="row-{{ $row['file_index'] ?? $index }}" class="grid gap-3 rounded-xl border border-gray-200 p-4 md:grid-cols-2 dark:border-gray-700">
                        <label class="text-sm">Título {{ $index + 1 }}<input wire:model="rows.{{ $index }}.title" required class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-gray-950 dark:bg-gray-900 dark:text-white"></label>
                        <label class="text-sm">Módulo<input wire:model="rows.{{ $index }}.module_title" placeholder="Sem módulo" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-gray-950 dark:bg-gray-900 dark:text-white"></label>
                        @if($type === 'video')
                            <label class="text-sm">URL do YouTube ou Vimeo<input type="url" wire:model.live.blur="rows.{{ $index }}.video_url" placeholder="https://youtu.be/..." class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-gray-950 dark:bg-gray-900 dark:text-white"></label>
                            @if(trim($row['video_url'] ?? '') !== '')
                                <label class="text-sm">Nível de acesso
                                    <select wire:model="rows.{{ $index }}.access_level" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-gray-950 dark:bg-gray-900 dark:text-white">
                                        <option value="public">Público</option>
                                        <option value="registered">Após cadastro</option>
                                        <option value="paid">Pago</option>
                                    </select>
                                </label>
                            @else
                                <p class="text-sm text-gray-600 dark:text-gray-400">Premium: título sem vídeo.</p>
                            @endif
                        @endif
                        @if($source === 'text')
                            <label class="text-sm md:col-span-2">Descrição (opcional)
                                <textarea wire:model="rows.{{ $index }}.description" rows="3" maxlength="10000" class="mt-1 block w-full rounded-lg border-gray-300 bg-white text-gray-950 dark:bg-gray-900 dark:text-white"></textarea>
                            </label>
                        @endif
                        @if(isset($row['file_index'], $retryErrors[$row['file_index']]))
                            <div class="md:col-span-2">
                                <p class="text-sm text-red-600" role="alert">{{ $retryErrors[$row['file_index']] }}</p>
                                <label class="block text-sm">Reenviar PDF de {{ $row['title'] }}
                                    <input type="file" accept="application/pdf,.pdf" wire:model="uploads.{{ $row['file_index'] }}" class="mt-2 block w-full">
                                </label>
                            </div>
                        @endif
                        <div class="flex gap-2"><x-filament::button color="gray" type="button" wire:click="moveRow({{ $index }}, 'up')" :disabled="$index === 0">Subir</x-filament::button><x-filament::button color="gray" type="button" wire:click="moveRow({{ $index }}, 'down')" :disabled="$index === count($rows) - 1">Descer</x-filament::button></div>
                    </div>
                @endforeach
                @foreach($errors->all() as $message)<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@endforeach
                <label class="flex items-center gap-3 text-sm"><input type="checkbox" wire:model="allowDuplicates">Confirmo títulos repetidos intencionalmente, se existirem.</label>
                <div class="flex gap-3"><x-filament::button type="submit" wire:loading.attr="disabled" wire:target="confirm">Confirmar importação</x-filament::button><x-filament::button color="gray" type="button" wire:click="restart">Recomeçar</x-filament::button></div>
            </form>
        @endif
    </div>
</x-filament-panels::page>
