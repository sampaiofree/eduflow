<form class="panel space-y-3" wire:submit="redeem({{ $welcome['welcome'] === 'manual' ? 'true' : 'false' }})" aria-labelledby="welcome-title">
    <h2 id="welcome-title" class="flex items-center gap-2">
        <x-heroicon-o-gift class="size-6 shrink-0 text-blue-600 dark:text-blue-300" />
        {{ $welcome['quantity'] }} {{ $welcome['quantity'] === 1 ? 'crédito' : 'créditos' }} de boas-vindas
    </h2>
    <p id="document-purpose">Informe seu CPF ou CNPJ para resgatar o benefício uma vez por pessoa ou empresa.
        {{ $welcome['validity'] ? 'Validade de '.$welcome['validity'].($welcome['validity'] == 1 ? ' dia' : ' dias').' após o resgate.' : 'Os créditos não vencem.' }}
    </p>
    @if(!$welcome['policy']['free'])
        <small>Créditos de uso único. Cancelar uma matrícula não devolve o crédito ao saldo.</small>
    @endif
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
        <label class="w-full sm:max-w-xs">CPF ou CNPJ
            <input wire:model="document" inputmode="numeric" autocomplete="off" required maxlength="20" placeholder="Somente números"
                aria-describedby="document-purpose{{ $errors->has('document') ? ' document-error' : '' }}" @error('document') aria-invalid="true" @enderror>
        </label>
        <button type="submit" class="primary shrink-0" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="redeem">Resgatar créditos</span>
            <span wire:loading wire:target="redeem" role="status">Validando…</span>
        </button>
    </div>
    @error('document')<p class="attention" id="document-error" role="alert">{{ $message }}</p>@enderror
</form>
