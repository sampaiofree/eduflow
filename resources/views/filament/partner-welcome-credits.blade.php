<form class="panel space-y-3" wire:submit="redeem({{ $welcome['welcome'] === 'manual' ? 'true' : 'false' }})" aria-labelledby="welcome-title">
    <h2 id="welcome-title" class="flex items-center gap-2">
        <x-heroicon-o-gift class="size-6 shrink-0 text-blue-600 dark:text-blue-300" />
        {{ $welcome['quantity'] }} {{ $welcome['quantity'] === 1 ? 'crédito' : 'créditos' }} de boas-vindas
    </h2>
    <p id="document-purpose">Cada escola pode resgatar o benefício uma vez. O CPF ou CNPJ, o e-mail e os números de WhatsApp não podem ter sido usados em outro resgate.
        {{ $welcome['validity'] ? 'Validade de '.$welcome['validity'].($welcome['validity'] == 1 ? ' dia' : ' dias').' após o resgate.' : 'Os créditos não vencem.' }}
    </p>
    @if(!$welcome['policy']['free'])
        <small>Créditos de uso único. Cancelar uma matrícula não devolve o crédito ao saldo.</small>
    @endif
    @if($welcome['pending'])
        @php($pendingEmail = in_array('email', $welcome['pending']))
        @php($pendingWhatsapp = in_array('whatsapp', $welcome['pending']))
        @if($pendingEmail || $pendingWhatsapp)
            <div class="notice flex flex-wrap items-center justify-between gap-3">
                <p>Confirme no perfil {{ $pendingEmail && $pendingWhatsapp ? 'seu e-mail e seu WhatsApp pessoal' : ($pendingEmail ? 'seu e-mail' : 'seu WhatsApp pessoal') }} para continuar.</p>
                <a class="secondary" href="{{ route('filament.admin.auth.profile') }}">Abrir perfil</a>
            </div>
        @endif
        @if(in_array('support', $welcome['pending']))
            <div class="notice flex flex-wrap items-center justify-between gap-3">
                <p>Confirme o WhatsApp de suporte da escola. Pode ser o mesmo número do seu perfil.</p>
                <button type="button" class="secondary" wire:click="mountAction('supportWhatsapp')">Confirmar WhatsApp de suporte</button>
            </div>
        @endif
    @else
        <div @class(['flex flex-col gap-3', 'sm:flex-row sm:items-end' => !($compact ?? false)])>
            <label class="w-full sm:max-w-xs">CPF ou CNPJ
                <input wire:model="document" inputmode="numeric" autocomplete="off" required maxlength="20" placeholder="Somente números"
                    aria-describedby="document-purpose{{ $errors->has('document') ? ' document-error' : '' }}" @error('document') aria-invalid="true" @enderror>
            </label>
            <button type="submit" class="primary shrink-0" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="redeem">Resgatar créditos</span>
                <span wire:loading wire:target="redeem" role="status">Validando…</span>
            </button>
        </div>
    @endif
    @error('document')<p class="attention" id="document-error" role="alert">{{ $message }}</p>@enderror
</form>
