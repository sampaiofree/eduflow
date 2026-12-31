<x-filament-panels::page>
    <x-filament::section heading="Matrícula automática" description="Conecte suas plataformas de pagamento e vincule códigos de ofertas aos planos da escola.">
        <x-filament::button tag="a" :href="\App\Filament\Resources\Schools\SchoolResource::getUrl('webhooks', ['record' => $this->getRecord()])" icon="heroicon-o-link">Gerenciar webhooks e ofertas</x-filament::button>
    </x-filament::section>
    <x-filament::section heading="E-mail (SMTP)">
        <form
            x-data
            x-on:submit.prevent="$wire.saveSmtp($refs.password.value); $refs.password.value = ''"
            class="space-y-6"
        >
            {{ $this->smtpForm }}

            <div class="space-y-2">
                <label for="school-smtp-password" class="text-sm font-medium">Senha SMTP</label>
                <x-filament::input.wrapper :valid="! $errors->has('smtpData.smtp_password')">
                    <x-filament::input
                        id="school-smtp-password"
                        type="password"
                        x-ref="password"
                        autocomplete="new-password"
                        maxlength="1024"
                        aria-describedby="school-smtp-password-help"
                    />
                </x-filament::input.wrapper>
                <p id="school-smtp-password-help" class="text-sm text-gray-600 dark:text-gray-400">
                    {{ $hasSmtpPassword ? 'Senha salva. Deixe em branco para manter a senha atual.' : 'Informe a senha usada para autenticar no servidor SMTP.' }}
                </p>
                @error('smtpData.smtp_password')
                    <p role="alert" class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex flex-wrap gap-3">
                <x-filament::button type="submit" wire:loading.attr="disabled">Salvar e-mail</x-filament::button>
                {{ $this->testSmtpAction }}
            </div>
        </form>
    </x-filament::section>

    <x-filament::section heading="Webhook do Chait">
        <form
            x-data
            x-on:submit.prevent="$wire.saveChait($refs.webhookUrl.value)"
            class="space-y-6"
        >
            {{ $this->chaitForm }}

            <div class="space-y-2">
                <label for="school-chait-url" class="text-sm font-medium">URL do webhook externo</label>
                <x-filament::input.wrapper :valid="! $errors->has('chaitData.chait_webhook_url')">
                    <x-filament::input
                        id="school-chait-url"
                        type="url"
                        :value="$this->getRecord()->chait_webhook_url"
                        x-ref="webhookUrl"
                        autocomplete="off"
                        aria-describedby="school-chait-url-help"
                    />
                </x-filament::input.wrapper>
                <p id="school-chait-url-help" class="text-sm text-gray-600 dark:text-gray-400">
                    {{ $hasChaitUrl ? 'URL salva. Você pode consultar ou editar o endereço acima.' : 'Cole a URL gerada em Configurações → Webhooks no Chait.' }}
                </p>
                @error('chaitData.chait_webhook_url')
                    <p role="alert" class="text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror
                <p class="text-sm text-gray-600 dark:text-gray-400">No modo Teste do Chait, use <strong>Testar webhook</strong> para mapear os campos com dados fictícios.</p>
                <p class="text-sm text-gray-600 dark:text-gray-400">Com o webhook ativo no Chait, use <strong>Enviar WhatsApp de teste</strong> para testar um número real. Mapeie <code>whatsapp</code> como destino e <code>mensagem</code> como texto.</p>
            </div>

            <div class="flex flex-wrap gap-3">
                <x-filament::button type="submit" wire:loading.attr="disabled">Salvar webhook</x-filament::button>
                {{ $this->testChaitAction }}
                {{ $this->testWhatsAppAction }}
                {{ $this->chaitReferenceAction }}
            </div>
        </form>
    </x-filament::section>
    @include('filament.resources.schools.pages.chait-messages', ['messageEvents' => $messageEvents])

    <x-filament::section heading="API de matrícula" collapsible collapsed>
        <div
            x-data="{ token: '' }"
            x-on:enrollment-token-generated.window="token = $event.detail.token; $nextTick(() => $refs.newToken.focus())"
            x-on:enrollment-token-cleared.window="token = ''"
            class="space-y-4"
        >
            <p class="text-sm text-gray-600 dark:text-gray-400">
                Envie compras confirmadas para <code>{{ rtrim(config('app.url'), '/').route('api.enrollments.store', absolute: false) }}</code> usando o token desta escola no cabeçalho Authorization Bearer.
            </p>
            <p class="text-sm font-medium">{{ $this->getRecord()->enrollment_api_token_hash ? 'Token ativo' : 'Nenhum token ativo' }}</p>
            <div x-show="token !== ''" x-cloak class="space-y-2" role="status">
                <label for="enrollment-api-token" class="text-sm font-medium">Copie o token agora. Ele será exibido uma única vez.</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="enrollment-api-token" x-ref="newToken" x-bind:value="token" readonly x-on:focus="$el.select()" />
                </x-filament::input.wrapper>
                <x-filament::button color="gray" type="button" x-on:click="token = ''">Ocultar token</x-filament::button>
            </div>
            <div class="flex flex-wrap gap-3">
                {{ $this->rotateEnrollmentTokenAction }}
                {{ $this->revokeEnrollmentTokenAction }}
            </div>
        </div>
    </x-filament::section>
</x-filament-panels::page>
