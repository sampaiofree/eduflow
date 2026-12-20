<x-filament-panels::page>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <x-filament::button :href="$backUrl" tag="a" color="gray" icon="heroicon-o-arrow-left">Voltar aos webhooks e ofertas</x-filament::button>
        <x-filament::badge :color="$webhook->enabled ? 'success' : 'gray'">{{ $webhook->stateLabel() }}</x-filament::badge>
    </div>
    <p class="text-sm font-medium">@if(app(\App\Services\EnrollmentWebhookSettings::class)->hasFinancialDestination($webhook)) Use o adaptador autenticado para aprovação e reversão de compras de créditos. @else Na plataforma de pagamento, selecione exclusivamente o evento de compra aprovada. Outros eventos podem liberar acesso indevidamente. @endif</p>
    <div class="grid gap-6 lg:grid-cols-2">
        <div class="space-y-6">
            <x-filament::section heading="1. Identificação e URL do webhook">
                <div class="space-y-5">
                    {{ $this->nameForm }}
                    <div x-data="{ url: '', copied: false, failed: false }" x-on:enrollment-webhook-url-cleared.window="url = ''; copied = false" class="space-y-3">
                        <label for="enrollment-webhook-url" class="text-sm font-medium">Sua URL de webhook</label>
                        <x-filament::input.wrapper>
                            <x-filament::input id="enrollment-webhook-url" readonly x-bind:value="url || 'URL secreta — clique em revelar ou copiar'" x-on:focus="$el.select()" class="min-w-0 font-mono text-sm" />
                        </x-filament::input.wrapper>
                        <div class="flex flex-wrap gap-3">
                            <x-filament::button color="gray" type="button" x-on:click="url = await $wire.revealUrl()">Revelar URL</x-filament::button>
                            <x-filament::button type="button" icon="heroicon-o-clipboard-document" x-on:click="url = await $wire.revealUrl(); try { await navigator.clipboard.writeText(url); copied = true; failed = false; setTimeout(() => copied = false, 3000) } catch { failed = true }">Copiar URL do webhook</x-filament::button>
                            {{ $this->rotateUrlAction }}
                        </div>
                        <p x-show="copied" x-cloak role="status" class="text-sm text-success-600 dark:text-success-400">URL copiada</p>
                        <p x-show="failed" x-cloak role="alert" class="text-sm">Selecione e copie a URL no campo acima.</p>
                        <p class="text-sm text-gray-600 dark:text-gray-400">Cole esta URL na plataforma de pagamento. Ela é uma credencial: mantenha-a em segredo.</p>
                    </div>
                </div>
            </x-filament::section>
            <x-filament::section heading="2. Payload de teste">
                <div class="space-y-4">
                    <div class="flex flex-wrap gap-3">{{ $this->receiveTestAction }}</div>
                    @if ($webhook->isTesting())
                        <div wire:poll.5s="refreshSample" role="status" class="text-sm text-primary-600 dark:text-primary-400">Aguardando evento até {{ $webhook->testing_until->format('H:i') }}. Nenhuma matrícula será criada.</div>
                    @endif
                    @if ($webhook->enabled)
                        <p class="text-sm text-gray-600 dark:text-gray-400">O JSON colado pode ser analisado sem interromper o recebimento. Para testar pela URL, desative o webhook primeiro.</p>
                    @endif
                    <form x-data x-on:submit.prevent="if (await $wire.analyzePayload($refs.payload.value)) { $refs.payload.value = '' }" class="space-y-3">
                        <label for="webhook-payload" class="text-sm font-medium">Ou cole um exemplo do JSON enviado pela plataforma</label>
                        <textarea id="webhook-payload" x-ref="payload" rows="10" maxlength="131072" autocomplete="off" spellcheck="false" class="w-full rounded-lg border border-gray-300 bg-white p-3 font-mono text-sm text-gray-950 dark:border-gray-700 dark:bg-gray-900 dark:text-white" placeholder="Cole aqui o JSON de exemplo da plataforma."></textarea>
                        <p class="text-sm text-gray-600 dark:text-gray-400">Prefira dados fictícios. Não cole senhas, credenciais, dados de cartão ou informações desnecessárias. O JSON completo não será armazenado. Compras recebidas em produção preservam os campos mapeados de forma criptografada para recuperar pendências.</p>
                        @error('payload')<p role="alert" class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                        <x-filament::button type="submit" color="gray" wire:loading.attr="disabled">Analisar payload</x-filament::button>
                    </form>
                </div>
            </x-filament::section>
        </div>
        <div class="space-y-6">
            <x-filament::section heading="3. Mapeamento dos campos" description="Selecione os campos do exemplo. As sugestões só serão salvas após sua confirmação.">
                <form wire:submit="save" class="space-y-6">
                    {{ $this->mappingForm }}
                    @if ($fields)
                        <div class="space-y-2 rounded-lg bg-gray-50 p-4 text-sm dark:bg-gray-900">
                            <p class="font-medium">Prévia da interpretação</p>
                            @foreach ($preview as $label => $sample)<p>{{ $label }}: {{ $sample }}</p>@endforeach
                            @if ($commercialError)<p role="alert" class="text-danger-600 dark:text-danger-400">{{ $commercialError }}</p>@endif
                            <p class="font-medium">Ofertas identificadas: {{ count($destinations) }}</p>
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-sm">
                                    <thead><tr><th class="p-2">Produto</th><th class="p-2">Oferta</th><th class="p-2">Curso</th><th class="p-2">Plano</th><th class="p-2">Situação</th></tr></thead>
                                    <tbody>
                                        @foreach ($destinations as $destination)
                                            <tr><td class="p-2">{{ $destination['product'] ?? '—' }}</td><td class="p-2">{{ $destination['offer'] }}</td><td class="p-2">{{ $destination['course'] ?? '—' }}</td><td class="p-2">{{ $destination['plan'] ?? '—' }}</td><td class="p-2">{{ $destination['status'] }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                    <div class="flex flex-wrap gap-3">
                        <x-filament::button type="submit" wire:loading.attr="disabled">Salvar webhook</x-filament::button>
                        <x-filament::button :href="$backUrl" tag="a" color="gray">Cancelar</x-filament::button>
                    </div>
                </form>
            </x-filament::section>
            <x-filament::section heading="Recebimento de compras">
                <div class="space-y-4">
                    @if ($diagnostic)<p class="text-sm" role="status">Último resultado: {{ $diagnostic['result'] }} — {{ $diagnostic['at'] }}</p>@endif
                    <p class="text-sm text-gray-600 dark:text-gray-400">Cadastre os identificadores em Ofertas vinculadas. A plataforma não precisa enviar IDs de curso ou plano. Homologue a integração com uma compra controlada antes de iniciar as vendas.</p>
                    <div class="flex flex-wrap gap-3">{{ $this->activateAction }} {{ $this->disableAction }}</div>
                    @foreach ($purchases as $purchase)
                        <div wire:key="purchase-{{ $purchase->id }}" class="space-y-2 rounded-lg bg-gray-50 p-4 text-sm dark:bg-gray-900">
                            <p>Estratégia original: {{ \App\Models\EnrollmentWebhook::IDENTIFICATION_STRATEGIES[$purchase->identification_strategy] }}</p>
                            <p class="font-medium">Compra #{{ $purchase->id }} — {{ $purchase->status === 'partial' ? 'Parcial' : 'Pendente' }} — {{ $purchase->created_at->format('d/m/Y H:i') }}</p>
                            @foreach ($purchase->results as $result)
                                <p>@if (isset($result['product_id']))Produto {{ $result['product_id'] }} + @endif Oferta {{ $result['offer_id'] }}: {{ $result['reason'] ?? ('Matrícula #'.$result['enrollment_id'].' — '.$result['status']) }}</p>
                            @endforeach
                            <x-filament::button color="gray" :disabled="! $webhook->enabled" wire:click="retryPurchase({{ $purchase->id }})" wire:loading.attr="disabled">Reprocessar pendências</x-filament::button>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
