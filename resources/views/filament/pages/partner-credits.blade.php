<x-filament-panels::page>
<div class="partner workspace">
    <a href="{{ \App\Filament\Pages\PartnerDashboard::getUrl() }}"><x-heroicon-m-arrow-left class="size-4" />Voltar aos meus cursos</a>
    <section class="panel space-y-3">
        <h2 class="flex items-center gap-2"><x-heroicon-o-circle-stack class="size-6 text-blue-600 dark:text-blue-300" />{{ $balance<0?'Dívida':'Créditos disponíveis' }} · {{ abs($balance) }}</h2>
        <p>Adicionar e publicar cursos é grátis. O saldo vale para toda a escola. Cada matrícula usa um crédito por curso oficial incluído, mesmo quando o plano libera só parte do conteúdo.</p>
        @foreach($expiry as $date)
            <p>{{ $date->total }} crédito(s) até {{ \Illuminate\Support\Carbon::parse($date->expires_at,'UTC')->setTimezone('America/Sao_Paulo')->subSecond()->format('d/m/Y') }}</p>
        @endforeach
    </section>
    @if($welcome)
        @include('filament.partner-welcome-credits')
    @elseif($balance <= 0 && $packages->isEmpty())
        <p class="attention">Não há créditos disponíveis para novas matrículas. Fale com o responsável pela plataforma para saber como obter créditos.</p>
    @endif
    @if($packages->isNotEmpty())
        <section class="space-y-4 pt-2" aria-labelledby="credit-packages-title">
            <div class="flex flex-wrap items-center justify-between gap-x-4">
                <h2 id="credit-packages-title">Comprar créditos</h2>
                <a href="{{ route('global-credits.show') }}#planos">Comparar pacotes <x-heroicon-m-arrow-right class="size-4" aria-hidden="true" /></a>
            </div>
            <div class="flex flex-wrap justify-center gap-4">
                @foreach($packages as $package)
                    @include('public.global-credit-package', ['package' => $package, 'inPanel' => true])
                @endforeach
            </div>
            <p class="notice text-sm">Use o mesmo e-mail da sua conta no pagamento. Após a aprovação, abra o link recebido por e-mail e confirme a escola que receberá os créditos.</p>
        </section>
    @endif
    @include('filament.pages.credit-statement', ['entries' => $entries])
</div>
</x-filament-panels::page>
