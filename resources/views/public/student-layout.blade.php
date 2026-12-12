@php
    $colors = app(\App\Services\BrandColor::class);
    $brandInk = $colors->onSurface($school->primary_color);
    $brandForeground = $colors->foreground($school->primary_color);
    $ctaForeground = $colors->foreground($school->cta_color);
    $ctaInk = $colors->onSurface($school->cta_color);
    $accessScreen = isset($screen) && in_array($screen, ['login', 'recover', 'reset', 'change'], true);
@endphp
<!DOCTYPE html>
<html lang="pt-BR" style="--school-primary: {{ $school->primary_color }}; --school-primary-ink: {{ $brandInk }}; --brand-foreground: {{ $brandForeground }}; --school-cta: {{ $school->cta_color }}; --school-cta-ink: {{ $ctaInk }}; --cta-foreground: {{ $ctaForeground }}; --footer-height: 0px;">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · {{ $school->name }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="student-area min-h-dvh bg-slate-50 text-slate-900 antialiased">
    <a class="skip-link" href="#main-content">Ir para o conteúdo</a>
    @unless($accessScreen)
        @include('public.student-header', ['authenticated' => $authenticated ?? false])
    @endunless
    <main id="main-content" class="student-main mx-auto w-full max-w-6xl px-4 py-6 sm:px-8 sm:py-10">
        @include('public.student-feedback')
        @yield('content')
    </main>
</body>
</html>
