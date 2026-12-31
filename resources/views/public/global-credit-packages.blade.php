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
            @forelse($packages as $package)
                @include('public.global-credit-package', ['package' => $package, 'inPanel' => false])
            @empty
                <p class="text-center text-slate-600">Novos pacotes estarão disponíveis em breve.</p>
            @endforelse
        </div>

        <div class="mx-auto mt-8 max-w-2xl space-y-3 text-center text-sm leading-relaxed text-slate-700">
            @if($packages->contains(fn ($package) => $package->bonus_credits > 0))
                <p>O bônus entra no saldo junto com os créditos comprados e segue a mesma validade e as mesmas regras de uso e recuperação.</p>
            @endif
            @if($preview || $hasDemo || (!$directCheckout && $salesOpen && (!$loggedIn || $canBuy)))
                <p>Na Kavoo, pague com o <strong>mesmo e-mail da sua conta {{ $brand }}</strong>. Depois da aprovação, abra o link recebido por e-mail e confirme a escola que receberá os créditos.</p>
            @endif
            @if(!$preview && $registrationOpen)
                <p>Prefere se cadastrar primeiro? <a class="font-semibold text-brand-ink underline underline-offset-4" href="{{ route('partner.create', ['origem' => 'creditos']) }}">Crie sua escola grátis</a></p>
            @elseif(!$preview && !$canBuy && $salesOpen)
                <p>A compra requer uma conta habilitada para administrar uma escola parceira.</p>
            @endif
        </div>
    </div>
</section>
