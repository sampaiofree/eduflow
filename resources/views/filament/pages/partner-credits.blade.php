<x-filament-panels::page>
<div class="partner workspace">
    <section class="panel space-y-3">
        <h2 class="flex items-center gap-2"><x-heroicon-o-circle-stack class="size-6 text-blue-600 dark:text-blue-300" />{{ $balance<0?'Dívida':'Créditos disponíveis' }} · {{ abs($balance) }}</h2>
        <p>Adicionar cursos não usa créditos. A escola compartilha o saldo entre cursos. Cada nova matrícula usa um crédito por curso oficial incluído, mesmo que o plano libere somente parte do curso.</p>
        @foreach($expiry as $date)
            <p>{{ $date->total }} crédito(s) até {{ \Illuminate\Support\Carbon::parse($date->expires_at,'UTC')->setTimezone('America/Sao_Paulo')->subSecond()->format('d/m/Y') }}</p>
        @endforeach
    </section>
    @if(!$redeemed && $options['welcome']!=='off')
        <form class="panel space-y-4" wire:submit="redeem({{ $options['welcome']==='manual'?'true':'false' }})">
            <h2>Boas-vindas · {{ $options['quantity'] }} créditos</h2>
            <p>{{ $options['validity'] ? 'Créditos válidos por '.$options['validity'].' dias após o resgate.' : 'Créditos sem vencimento.' }}</p>
            @if(!$options['policy']['free'])
                <p>Créditos de uso único. Cancelar a matrícula não devolve o crédito ao saldo.</p>
            @endif
            <label class="max-w-md">CPF ou CNPJ<input wire:model="document" inputmode="numeric" required maxlength="20" aria-describedby="document-purpose"></label>
            <small id="document-purpose">O documento é necessário apenas para resgatar o benefício, limitado a um por pessoa ou empresa.</small>
            @if($errors->any())<p class="attention" role="alert">{{ $errors->first() }}</p>@endif
            <button class="primary max-sm:w-full">{{ $options['welcome']==='manual'?'Resgatar créditos':'Validar documento' }}</button>
        </form>
    @endif
    @if($packages->isNotEmpty())
        <section class="panel space-y-3">
            <h2>Comprar créditos</h2>
            <a href="{{ route('global-credits.show') }}#planos">Comparar pacotes e consultar o catálogo</a>
            <p>Use o e-mail da sua conta no pagamento. Depois, confirme a escola pelo link que receber por e-mail.</p>
            <div class="flex flex-wrap gap-3">
                @foreach($packages as $package)
                    <a class="primary max-sm:w-full" href="{{ $package->checkout_url }}" target="_blank" rel="noopener noreferrer">
                        {{ $package->quantity }} créditos @if($package->bonus_credits)+ {{ $package->bonus_credits }} de bônus @endif por R$ {{ number_format($package->price_cents/100,2,',','.') }}
                        · {{ $package->validity_days ? 'Validade de '.$package->validity_days.' dias' : 'Sem vencimento' }}
                    </a>
                @endforeach
            </div>
        </section>
    @endif
    @include('filament.pages.credit-statement', ['entries' => $entries])
</div>
</x-filament-panels::page>
