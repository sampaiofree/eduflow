<dialog id="pix-dialog" data-pix-dialog aria-labelledby="pix-title"
    class="fixed inset-x-0 top-auto bottom-0 m-0 mx-auto max-h-[95dvh] w-full max-w-2xl flex-col overflow-hidden rounded-t-3xl bg-white text-slate-950 shadow-2xl backdrop:bg-slate-950/60 open:flex sm:inset-y-0 sm:my-auto sm:w-[calc(100%-2rem)] sm:rounded-3xl">
    <header class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-5 py-3 sm:px-7">
        <h2 id="pix-title" tabindex="-1" autofocus class="flex items-center gap-2 text-xl font-extrabold tracking-tight">
            <i data-lucide="qr-code" class="size-6 text-brand-ink" aria-hidden="true"></i>
            Pagamento com Pix
        </h2>
        <form method="dialog">
            <button type="submit" aria-label="Fechar pagamento" class="icon-button"><i data-lucide="x" aria-hidden="true"></i></button>
        </form>
    </header>
    <div data-pix-body class="min-h-0 overflow-y-auto overscroll-contain px-5 pt-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] sm:px-7 sm:py-6">
        <div data-pix-loading role="status" class="flex items-center justify-center gap-3 py-8 text-sm font-semibold">
            <span aria-hidden="true" class="size-5 rounded-full border-2 border-brand/20 border-t-brand-ink motion-safe:animate-spin"></span>
            Carregando dados do Pix…
        </div>
        <div data-pix-error class="space-y-4 text-center" hidden>
            <p role="alert" data-pix-message></p>
            <button type="button" data-pix-retry class="button-secondary">Tentar novamente</button>
        </div>
        <div data-pix-content class="space-y-5" hidden>
            <div role="status" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-brand/5 p-4">
                <div class="min-w-0 flex-1 basis-48">
                    <p data-pix-school class="text-sm font-semibold text-brand-ink"></p>
                    <h3 data-pix-course class="font-bold"></h3>
                    <p data-pix-plan class="text-sm text-slate-600"></p>
                </div>
                <div>
                    <p class="text-sm font-medium text-slate-600">Total à vista</p>
                    <strong data-pix-amount class="text-2xl font-extrabold tracking-tight tabular-nums sm:text-3xl"></strong>
                </div>
            </div>
            <section aria-labelledby="pix-pay-title" class="grid items-center gap-3 sm:grid-cols-[minmax(0,1fr)_13rem] sm:gap-6">
                <div class="min-w-0 space-y-3">
                    <h3 class="font-bold" id="pix-pay-title">1. Pague no aplicativo do banco</h3>
                    <p class="text-sm text-slate-600">Copie o código e use a opção <strong>Pix Copia e Cola</strong> no seu banco ou escaneie o QR Code.</p>
                    <p data-pix-enter-amount class="rounded-lg bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-950" hidden>
                        Digite <span data-pix-value></span> no banco. Este código vem sem valor.
                    </p>
                    <p class="text-sm text-slate-600">Confira o valor e o nome de quem vai receber antes de confirmar. A escola informou <strong data-pix-recipient class="text-slate-950"></strong>.</p>
                    <button type="button" data-pix-copy class="button-primary w-full text-base">
                        <i data-lucide="copy" class="size-5 shrink-0" aria-hidden="true"></i>Copiar código Pix
                    </button>
                    <p data-pix-feedback role="status" class="text-sm font-semibold text-brand-ink empty:hidden"></p>
                    <input type="text" data-pix-code readonly hidden autocomplete="off" aria-label="Código Pix para copiar" class="min-h-12 w-full rounded-lg border border-slate-400 px-3 font-mono text-base">
                </div>
                <details data-pix-scan class="group rounded-xl border border-slate-200">
                    <summary class="flex min-h-11 items-center justify-center gap-2 text-sm font-semibold text-brand-ink">
                        Usar QR Code <i data-lucide="chevron-down" class="size-4 group-open:rotate-180" aria-hidden="true"></i>
                    </summary>
                    <img data-pix-qr width="240" height="240" alt="QR Code para pagar com Pix" class="mx-auto mb-2 aspect-square h-auto w-full max-w-60">
                </details>
            </section>
            <section aria-labelledby="pix-proof-title" class="space-y-2 border-t border-slate-200 pt-4">
                <h3 id="pix-proof-title" class="font-bold">2. Envie o comprovante à escola</h3>
                <p class="text-sm text-slate-600">Abra a conversa no WhatsApp e anexe o comprovante. A escola vai conferir o pagamento e liberar seu acesso.</p>
                <a data-pix-whatsapp target="_blank" rel="noopener noreferrer" class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl border border-emerald-700 bg-emerald-50 px-3 py-2 text-center font-bold text-emerald-900 hover:bg-emerald-100">
                    <i data-lucide="message-circle" class="size-5 shrink-0" aria-hidden="true"></i>
                    <span>Abrir WhatsApp da escola<span class="sr-only"> em outra aba</span></span>
                    <i data-lucide="external-link" class="size-4 shrink-0" aria-hidden="true"></i>
                </a>
            </section>
        </div>
    </div>
</dialog>
