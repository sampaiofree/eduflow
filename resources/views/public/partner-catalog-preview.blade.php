<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $item->title }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-catalog-preview class="h-dvh bg-slate-100 pb-0 text-slate-950">
    @if($embed)
        <main class="grid h-full place-items-center bg-slate-950">
            <div class="w-full max-w-[calc(100dvh*16/9)]">
                @include('public.lesson-player', ['title' => $item->title])
            </div>
        </main>
    @elseif($materialReader)
        @include('public.material-reader', ['preview' => true, 'catalogPreview' => true])
    @else
        <main class="grid h-full place-content-center justify-items-center gap-4 p-6 text-center">
            <p role="alert">Conteúdo temporariamente indisponível.</p>
            <a href="{{ request()->url() }}" class="button-secondary px-4">Tentar novamente</a>
        </main>
    @endif
</body>
</html>
