<dialog wire:ignore aria-labelledby="enrollment-access-title"
    class="partner workspace m-auto w-full max-w-lg rounded-2xl bg-(--admin-surface) p-5 text-(--admin-text) shadow-xl backdrop:bg-slate-950/60 sm:p-6"
    x-data="{
        phone: '', message: '', firstAccess: false, copied: false, manual: false,
        get whatsapp() {
            return /^[1-9][0-9]{9,14}$/.test(this.phone) ? 'https://wa.me/' + this.phone : null
        },
        show({ phone, message, firstAccess }) {
            this.phone = phone
            this.message = message
            this.firstAccess = firstAccess
            this.copied = this.manual = false
            this.$nextTick(() => this.$root.showModal())
        },
        clear() {
            this.message = this.phone = ''
            this.$refs.message.value = ''
        },
        async copy() {
            this.copied = false
            try {
                await navigator.clipboard.writeText(this.message)
                this.copied = true
                this.manual = false
            } catch {
                this.manual = true
                this.$refs.message.select()
            }
        }
    }"
    x-on:student-access-ready.window="show($event.detail)"
    x-on:close="clear()"
    x-on:pagehide.window="$el.close(); clear()">
    <div class="flex items-center justify-between gap-3">
        <h2 id="enrollment-access-title">Matrícula confirmada</h2>
        <button type="button" aria-label="Fechar" x-on:click="$root.close()">
            <x-heroicon-o-x-mark class="size-5" aria-hidden="true" />
        </button>
    </div>
    <p class="text-sm">Copie a mensagem e envie somente ao WhatsApp do aluno <strong x-text="'+' + phone"></strong>.</p>
    <textarea x-ref="message" x-bind:value="message" readonly autocomplete="off" spellcheck="false" rows="8"
        aria-label="Mensagem de acesso do aluno" class="w-full text-sm" x-on:focus="$el.select()"></textarea>
    <p class="text-sm text-(--admin-muted)" x-text="firstAccess
        ? 'A senha só aparece agora. O aluno já pode entrar e estudar.'
        : 'O aluno já tem conta. A senha dele foi mantida.'"></p>
    <div class="flex flex-wrap gap-2">
        <button type="button" autofocus class="primary grow" x-on:click="copy()">
            <x-heroicon-o-document-duplicate class="size-5" aria-hidden="true" />
            <span aria-live="polite" x-text="copied ? 'Mensagem copiada' : 'Copiar mensagem'">Copiar mensagem</span>
        </button>
        <a class="secondary grow" x-bind:href="whatsapp" target="_blank" rel="noopener noreferrer">
            Abrir WhatsApp <x-heroicon-m-arrow-top-right-on-square class="size-4" aria-hidden="true" />
        </a>
    </div>
    <p role="status" class="text-sm" x-show="copied || manual" x-text="manual ? 'Copie o texto selecionado e cole na conversa.' : 'Abra o WhatsApp e cole a mensagem na conversa.'"></p>
</dialog>
