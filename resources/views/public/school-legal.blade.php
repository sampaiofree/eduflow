<!DOCTYPE html>
<html lang="pt-BR" style="--school-primary: {{ $school->primary_color }}; --school-primary-ink: {{ $brandInk }}; --footer-height: 0px;">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ $school->primary_color }}">
    <title>{{ $title }} · {{ $school->name }}</title>
    @vite('resources/css/app.css')
</head>
<body class="bg-slate-50 text-slate-900 antialiased">
    <a href="#main-content" class="skip-link">Pular para o conteúdo</a>
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-3xl flex-col gap-4 px-5 py-6 sm:flex-row sm:items-center sm:justify-between sm:px-8">
            <p class="font-bold text-brand-ink">
                @if($school->logo_design)
                    @include('public.school-logo-design')
                @else
                    {{ $school->name }}
                @endif
            </p>
            <nav aria-label="Informações legais" class="flex flex-wrap gap-4 text-sm font-semibold">
                <a href="{{ $school->effectiveTermsUrl() }}" @unless($isPrivacy) aria-current="page" @endunless class="underline underline-offset-4">Termos</a>
                <a href="{{ $school->effectivePrivacyUrl() }}" @if($isPrivacy) aria-current="page" @endif class="underline underline-offset-4">Privacidade</a>
            </nav>
        </div>
    </header>
    <main id="main-content" class="mx-auto grid max-w-3xl gap-8 px-5 py-8 sm:px-8 sm:py-12">
        <h1 class="text-3xl font-extrabold tracking-tight sm:text-4xl">{{ $title }}</h1>
        <section aria-labelledby="school-details-title" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-5 text-sm leading-relaxed sm:p-6">
            <h2 id="school-details-title" class="text-base font-bold">Informações da escola</h2>
            <p>{{ $school->name }}</p>
            @if(filled($school->legal_info))
                <h3 class="font-semibold">Dados legais do vendedor</h3>
                <p class="whitespace-pre-line">{{ $school->legal_info }}</p>
            @endif
            @if(filled($school->supportWhatsapp()))
                <a href="https://wa.me/{{ $school->supportWhatsapp() }}" class="w-fit font-semibold text-brand-ink underline underline-offset-4" target="_blank" rel="noopener noreferrer">WhatsApp: +{{ $school->supportWhatsapp() }}</a>
            @endif
        </section>
        <article aria-label="{{ $title }}" class="whitespace-pre-line text-base leading-8 text-slate-700">{{ $text }}</article>
    </main>
</body>
</html>
