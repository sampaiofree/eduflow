@php($quantityLabel = number_format($package->quantity, 0, ',', '.').($package->quantity === 1 ? ' crédito' : ' créditos'))
@php($total = $package->quantity + $package->bonus_credits)
<article @class([
    'flex min-w-0 max-w-md grow basis-72 flex-col border shadow-sm',
    'rounded-3xl border-blue-100 bg-white p-6 lg:p-8' => !$inPanel,
    'credit-package rounded-2xl border-(--admin-border) bg-(--admin-surface) p-5 sm:p-6' => $inPanel,
])>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="font-bold text-brand-ink">{{ $package->label }}</h3>
        @if($package->sales_badge)
            <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-brand-ink">{{ $package->sales_badge }}</span>
        @endif
    </div>
    @if(filled($package->description))
        <p class="mt-2 text-sm whitespace-pre-line wrap-anywhere text-slate-600">{{ $package->description }}</p>
    @endif
    <p class="mt-2 text-3xl font-bold tracking-tight">{{ $quantityLabel }}</p>
    @if($package->bonus_credits)
        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm">
            <span class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-50 px-2.5 py-1.5 font-bold text-emerald-800">
                <x-heroicon-o-gift class="size-5" aria-hidden="true" />
                + {{ number_format($package->bonus_credits, 0, ',', '.') }} de bônus
            </span>
            <span class="font-semibold">{{ number_format($total, 0, ',', '.') }} créditos no total</span>
        </div>
    @endif
    <div class="my-6 grow border-t border-slate-200 pt-6">
        @if($package->price_cents !== null)
            @if($package->original_price_cents > $package->price_cents && $package->price_cents > 0)
                @php($savings = $package->original_price_cents - $package->price_cents)
                @php($discount = intdiv($savings * 100, $package->original_price_cents))
                <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <p class="text-sm text-slate-600">De <s class="line-through">R$ {{ number_format($package->original_price_cents / 100, 2, ',', '.') }}</s></p>
                    <span class="rounded-full bg-orange-100 px-2.5 py-1 text-xs font-bold text-orange-900">{{ $discount ? $discount.'%' : 'Menos de 1%' }} de desconto</span>
                </div>
                <p class="mt-2 text-3xl font-extrabold tracking-tight"><span class="text-base font-semibold">Por</span> R$ {{ number_format($package->price_cents / 100, 2, ',', '.') }}</p>
                <p class="mt-1 text-sm font-semibold text-emerald-800">Você economiza R$ {{ number_format($savings / 100, 2, ',', '.') }}</p>
            @else
                <p class="text-2xl font-bold tracking-tight">R$ {{ number_format($package->price_cents / 100, 2, ',', '.') }}</p>
            @endif
            <p class="mt-1 text-sm text-slate-600">{{ $package->price_cents < $total ? 'Menos de R$ 0,01' : 'Cerca de R$ '.number_format($package->price_cents / 100 / $total, 2, ',', '.') }} por crédito{{ $package->bonus_credits ? ' com o bônus' : '' }}</p>
        @else
            <p class="font-semibold text-slate-600">Preço em breve</p>
        @endif
        <p class="mt-6 flex items-center gap-2 text-sm">
            <x-heroicon-o-clock class="size-5 shrink-0 text-brand-ink" aria-hidden="true" />
            {{ $package->validity_days ? 'Validade de '.$package->validity_days.($package->validity_days === 1 ? ' dia' : ' dias').' após a ativação' : 'Sem vencimento' }}
        </p>
        <p class="mt-3 flex items-center gap-2 text-sm">
            <x-heroicon-o-credit-card class="size-5 shrink-0 text-brand-ink" aria-hidden="true" />Pagamento único
        </p>
    </div>
    @if($inPanel)
        <a class="primary w-full" href="{{ $package->checkout_url }}" target="_blank" rel="noopener noreferrer">
            Comprar {{ $quantityLabel }} <x-heroicon-m-arrow-up-right class="size-4 shrink-0" aria-hidden="true" />
        </a>
    @elseif($preview)
        <button type="button" disabled class="button-primary pointer-events-none">
            Comprar {{ $quantityLabel }} <x-heroicon-m-arrow-up-right class="size-4 shrink-0" aria-hidden="true" />
        </button>
    @elseif($package->demo || ($package->available && $canBuy && $package->checkout_url))
        <a href="{{ $package->demo ? '#demonstracao-'.$package->quantity : $package->checkout_url }}" class="button-primary" rel="noopener noreferrer">
            @if($directCheckout && !$package->demo)
                Comprar agora <span class="sr-only">{{ $quantityLabel }}</span>
            @else
                Comprar {{ $quantityLabel }}
            @endif
            <x-heroicon-m-arrow-up-right class="size-4 shrink-0" aria-hidden="true" />
        </a>
        @if($package->demo)
            <div id="demonstracao-{{ $package->quantity }}" class="mt-4 hidden scroll-mt-64 rounded-xl bg-blue-50 p-4 text-sm leading-relaxed target:block">
                <strong>Simulação de compra · {{ $package->label }}</strong>
                <p class="mt-1">Aqui você seguiria para o pagamento na Kavoo. Nenhuma cobrança foi feita.</p>
                <a href="#planos" class="mt-2 inline-block font-semibold text-brand-ink underline">Voltar aos pacotes</a>
            </div>
        @endif
    @elseif($package->available && !$loggedIn)
        <a href="{{ route('global-credits.login') }}" class="button-primary">
            Entrar para comprar <span class="sr-only">{{ $quantityLabel }}</span><x-heroicon-m-arrow-right class="size-5 shrink-0" aria-hidden="true" />
        </a>
    @else
        <p class="rounded-xl bg-slate-100 p-3.5 text-center font-semibold text-slate-600">
            {{ $package->available ? 'Para escolas parceiras' : 'Vendas em breve' }}
        </p>
    @endif
</article>
