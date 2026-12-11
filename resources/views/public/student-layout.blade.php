@php
    $colors = app(\App\Services\BrandColor::class);
    $brandInk = $colors->onSurface($school->primary_color);
    $brandForeground = $colors->foreground($school->primary_color);
@endphp
<!DOCTYPE html>
<html lang="pt-BR" style="--school-primary: {{ $school->primary_color }}; --school-primary-ink: {{ $brandInk }}; --brand-foreground: {{ $brandForeground }}; --footer-height: 0px;">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · {{ $school->name }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="student-area min-h-dvh bg-slate-50 text-slate-900 antialiased">
    <a class="skip-link" href="#main-content">Ir para o conteúdo</a>
    @include('public.student-header', ['authenticated' => $authenticated ?? false])
    <main id="main-content" class="mx-auto w-full max-w-5xl px-4 py-8 sm:py-12">
        @include('public.student-feedback')
        @yield('content')
    </main>
</body>
</html>
