<section id="planos" class="bg-blue-50 py-16 lg:py-24">
    <div class="page-width">
        <div class="mx-auto max-w-2xl text-center">
            <p class="eyebrow justify-center">Pacotes de créditos globais</p>
            <h2>Quantas matrículas você quer abrir?</h2>
            @if($preview)
                <p class="mt-4 font-semibold text-brand-ink">Prévia do Super Admin com rascunhos. Compras desativadas.</p>
            @endif
            @if($packages->isNotEmpty())
                <p class="mt-5 leading-relaxed text-slate-600">Para cursos individuais, conte um crédito por matrícula. Para combos, multiplique as matrículas pelo número de cursos oficiais diferentes em cada combo.</p>
            @endif
            @if($directCheckout && $salesOpen)
                <p class="mt-4 leading-relaxed text-brand-ink">Pague direto na Kavoo. Após a aprovação, você receberá um link por e-mail para criar ou escolher sua escola. <strong>Já tem conta? Use o mesmo e-mail na compra.</strong></p>
            @endif
        </div>

        <div class="mt-10 flex flex-wrap justify-center gap-5">
            @if($registrationOpen || $registrationPreview)
                <article class="flex min-w-0 max-w-md grow basis-72 flex-col rounded-3xl border border-blue-100 bg-white p-6 shadow-sm lg:p-8">
                    <h3 class="font-bold text-brand-ink">Cadastro gratuito</h3>
                    <p class="mt-2 text-3xl font-bold tracking-tight">Crie sua escola</p>
                    <div class="my-6 grow border-t border-slate-200 pt-6">
                        <p class="text-2xl font-bold tracking-tight">R$ 0,00</p>
                        <p class="mt-1 text-sm text-slate-600">Sem compra inicial de créditos</p>
                        <p class="mt-6 flex items-center gap-2 text-sm">
                            <x-heroicon-o-squares-2x2 class="size-5 shrink-0 text-brand-ink" aria-hidden="true" />Monte seu catálogo de cursos
                        </p>
                        <p class="mt-3 flex items-center gap-2 text-sm">
                            <x-heroicon-o-tag class="size-5 shrink-0 text-brand-ink" aria-hidden="true" />Defina seus preços
                        </p>
                    </div>
                    @if($registrationPreview)
                        <p class="mb-3 text-center text-sm text-slate-600">Prévia do Super Admin</p>
                        <button type="button" disabled class="button-primary pointer-events-none">Começar gratuitamente</button>
                    @else
                        <a href="{{ route('partner.create', ['origem' => 'creditos']) }}" class="button-primary">
                            Começar gratuitamente <x-heroicon-m-arrow-right class="size-5 shrink-0" aria-hidden="true" />
                        </a>
                    @endif
                </article>
            @endif
            @forelse($packages as $package)
                @include('public.global-credit-package', ['package' => $package, 'inPanel' => false])
            @empty
                <p class="w-full text-center text-slate-600">Novos pacotes estarão disponíveis em breve.</p>
            @endforelse
        </div>

        <div class="mx-auto mt-8 max-w-2xl space-y-3 text-center text-sm leading-relaxed text-slate-700">
            @if($packages->contains(fn ($package) => $package->bonus_credits > 0))
                <p>O bônus entra no saldo junto com os créditos comprados e segue a mesma validade e as mesmas regras de uso e recuperação.</p>
            @endif
            @if($preview || $hasDemo || (!$directCheckout && $salesOpen && (!$loggedIn || $canBuy)))
                <p>Na Kavoo, pague com o <strong>mesmo e-mail da sua conta {{ $brand }}</strong>. Depois da aprovação, abra o link recebido por e-mail e confirme a escola que receberá os créditos.</p>
            @endif
            @if(!$preview && !$registrationOpen && !$canBuy && $salesOpen)
                <p>A compra requer uma conta habilitada para administrar uma escola parceira.</p>
            @endif
        </div>
    </div>
</section>
