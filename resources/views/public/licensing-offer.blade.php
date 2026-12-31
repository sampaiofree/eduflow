<!DOCTYPE html>
<html lang="pt-BR" style="--school-primary: {{ $school->primary_color }}; --school-cta: {{ $school->cta_color }}; --school-primary-ink: {{ app(\App\Services\BrandColor::class)->onSurface($school->primary_color) }}; --school-cta-ink: {{ app(\App\Services\BrandColor::class)->onSurface($school->cta_color) }}; --cta-foreground: {{ app(\App\Services\BrandColor::class)->foreground($school->cta_color) }}; --footer-height: 0px;">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $offer->headline }} · {{ $school->name }}</title>
    @if($preview)<meta name="robots" content="noindex,nofollow">@endif
    @vite('resources/css/app.css')
</head>
<body class="bg-slate-50 text-slate-900 antialiased">
<header class="border-b border-slate-200 bg-white">
    <div class="mx-auto max-w-4xl px-5 py-5 font-bold text-brand-ink">
        @if($school->logo_design)
            @include('public.school-logo-design')
        @elseif($school->logo_path)
            <img src="{{ route('student.logo', $school->slug) }}" alt="{{ $school->name }}" class="mb-2 h-10 w-auto object-contain">
        @else
            {{ $school->name }}
        @endif
        @if($preview) · Prévia administrativa @endif
    </div>
</header>
<main class="mx-auto grid max-w-4xl gap-8 px-5 py-8 sm:py-12">
    <section class="grid gap-4"><p class="font-semibold text-brand-ink">Venda o curso com sua marca</p><h1 class="text-3xl font-extrabold sm:text-4xl">{{ $offer->headline }}</h1>
        @if($offer->cover_path || ! $offer->sourceCourse->coverDesign())
            <img src="{{ route($preview ? 'licensing.preview.cover' : 'licensing.cover', $offer->public_key) }}" alt="{{ $offer->headline }}" class="w-full rounded-2xl object-contain">
        @else
            <div class="overflow-hidden rounded-2xl">
                @include('public.cover-design', ['design' => $offer->sourceCourse->coverDesign(), 'coverTitle' => $offer->sourceCourse->title])
            </div>
        @endif
        <p class="whitespace-pre-line text-slate-700">{{ $offer->summary }}</p><p class="font-semibold">{{ $counts->get('video', 0) }} {{ $counts->get('video', 0) === 1 ? 'aula' : 'aulas' }} · {{ $counts->get('pdf', 0) }} {{ $counts->get('pdf', 0) === 1 ? 'apostila' : 'apostilas' }}</p><p class="text-sm text-slate-600">Cada matrícula que usa esta licença consome um crédito. Sua escola utiliza seu próprio armazenamento e canais de entrega.</p></section>
    <section aria-label="Pacotes de créditos" class="grid gap-4 sm:grid-cols-2">
        @forelse($packages as $package)
            <article class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"><h2 class="text-xl font-bold">{{ $package->label }}</h2><p class="text-2xl font-extrabold text-brand-ink">{{ $package->quantity }} créditos</p><p>{{ $package->is_free ? 'Gratuito' : 'R$ '.number_format($package->price_cents / 100, 2, ',', '.').' · Pagamento único' }} · {{ $package->validity_days ? $package->validity_days.' dias' : 'Sem vencimento' }}</p>
                @if($package->is_free && !$offer->recovery_policy['free'])
                    <p>Créditos de uso único. Cancelar a matrícula não devolve o crédito ao saldo.</p>
                @endif
                @if(!$preview && !$package->is_free)
                    @if(in_array($package->id, $globalPackages, true))
                        <a class="button-primary" href="{{ route('global-credits.show') }}#planos">Ver créditos globais</a>
                    @else
                        <a class="button-primary" href="{{ $package->checkout_url }}" rel="noopener noreferrer">Comprar {{ $package->quantity }} créditos</a>
                    @endif
                @endif
                @if(!$preview && $package->is_free && Route::has('licensing.free.form'))<a class="button-primary" href="{{ route('licensing.free.form', [$offer->public_key, $package->id]) }}">Resgatar créditos</a>@endif
            </article>
        @empty
            <p>Nenhum pacote disponível no momento.</p>
        @endforelse
    </section>
    <footer class="flex flex-wrap gap-4 border-t border-slate-200 pt-4 text-sm"><a href="{{ $school->effectiveTermsUrl() }}">Termos de uso</a><a href="{{ $school->effectivePrivacyUrl() }}">Privacidade</a></footer>
</main>
</body></html>
