<x-filament::section heading="Mensagens do WhatsApp" description="Personalize o texto de cada evento desta escola. O EduFlow preenche as variáveis antes do envio.">
    <form
        x-data="{
            events: @js($messageEvents),
            selected: 'student.enrollment_added',
            errorEvent: null,
            init() {
                for (const event of Object.values(this.events)) event.draft = event.saved
            },
            get current() { return this.events[this.selected] },
            get preview() {
                return this.current.draft.replace(/\{[a-z_]+\}/g, key => this.current.variables[key] ?? key)
            },
            insert(variable) {
                const field = this.$refs.message
                field.setRangeText(variable, field.selectionStart, field.selectionEnd, 'end')
                this.current.draft = field.value
                field.focus()
            },
            async save() {
                const key = this.selected
                const text = this.current.draft
                this.errorEvent = null
                if (await this.$wire.saveChaitMessage(key, text)) {
                    this.events[key].saved = text
                } else {
                    this.errorEvent = key
                }
            }
        }"
        x-on:submit.prevent="save()"
        class="space-y-5 text-sm"
    >
        <div class="max-w-md space-y-2">
            <label for="chait-message-event" class="font-medium">Evento</label>
            <x-filament::input.wrapper>
                <x-filament::input.select id="chait-message-event" x-model="selected">
                    @foreach ($messageEvents as $event => $definition)
                        <option value="{{ $event }}">{{ $definition['label'] }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <div class="min-w-0 space-y-3">
                <label for="chait-message" class="font-medium">Mensagem</label>
                <textarea
                    id="chait-message" x-ref="message" x-model="events[selected].draft"
                    rows="10" maxlength="4096" aria-describedby="chait-required chait-format"
                    class="block w-full rounded-lg border border-gray-300 bg-white p-3 text-sm leading-6 text-gray-950 focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-700 dark:bg-gray-900 dark:text-white"
                ></textarea>
                @error('chaitMessage')
                    <p x-show="errorEvent === selected" role="alert" class="text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror
                <p id="chait-required" class="text-gray-600 dark:text-gray-400">Clique para inserir no texto. O asterisco indica uma variável obrigatória.</p>
                <div class="flex flex-wrap gap-2">
                    <template x-for="variable in Object.keys(current.variables)" :key="variable">
                        <button
                            type="button" x-on:click="insert(variable)" x-bind:title="current.variables[variable]"
                            class="rounded-md bg-primary-50 px-2.5 py-1.5 font-mono text-xs font-medium text-primary-700 hover:bg-primary-100 dark:bg-primary-500/10 dark:text-primary-300 dark:hover:bg-primary-500/20"
                        >
                            <span x-text="variable"></span><span x-show="current.required.includes(variable)" aria-label="obrigatória">*</span>
                        </button>
                    </template>
                </div>
                <p id="chait-format" class="text-xs text-gray-600 dark:text-gray-400">Use *negrito*, _itálico_, emojis e quebras de linha. Em matrículas agrupadas, {curso} lista todos os cursos.</p>
            </div>

            <div class="min-w-0 space-y-3">
                <h3 class="font-medium">Prévia com dados de exemplo</h3>
                <div class="rounded-xl bg-emerald-50 p-4 dark:bg-emerald-950/40">
                    <p class="rounded-xl rounded-tr-sm bg-white p-4 leading-6 wrap-anywhere whitespace-pre-wrap text-gray-950 shadow-sm dark:bg-gray-800 dark:text-white" x-text="preview"></p>
                </div>
                <p class="text-gray-600 dark:text-gray-400">O teste usa a última mensagem salva. A formatação será aplicada pelo WhatsApp.</p>
                <p x-cloak x-show="current.draft !== current.saved" class="font-medium text-amber-700 dark:text-amber-400" role="status">Há alterações por salvar neste evento.</p>
            </div>
        </div>

        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit" wire:loading.attr="disabled">Salvar mensagem</x-filament::button>
            <x-filament::button type="button" color="gray" x-on:click="$wire.mountAction('testWhatsApp', { event: selected })" x-bind:disabled="current.draft !== current.saved">Testar esta mensagem</x-filament::button>
            <x-filament::button type="button" color="gray" outlined x-on:click="current.draft = current.default">Restaurar padrão</x-filament::button>
        </div>
    </form>
</x-filament::section>
