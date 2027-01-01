<!DOCTYPE html>
<html lang="pt-BR" class="school-sales" style="--school-primary: {{ $school->primary_color }}; --school-primary-ink: {{ $brandInk }}; --brand-foreground: {{ $primaryForeground }}; --school-cta: {{ $school->cta_color }}; --cta-foreground: {{ $ctaForeground }}; --footer-height: 0px;">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ $school->primary_color }}">
    <title>{{ $school->name }} · Cursos online</title>
    <link rel="canonical" href="{{ $canonical }}">
    <meta name="description" content="{{ $description }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:title" content="{{ $school->name }} · {{ ($page['title'] ?? null) ?: 'Cursos online' }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:image" content="{{ route('public.school.image', [$school->slug, 'v' => $school->updated_at?->timestamp]) }}">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Cursos online da {{ $school->name }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white antialiased">
    <a href="#cursos" class="skip-link">Pular para os cursos</a>
    <header class="border-b border-slate-200">
        <div class="page-width flex min-h-18 items-center justify-between gap-3 py-3 md:min-h-21">
            <a href="{{ route('public.school', [$school->slug] + $attribution) }}" class="flex min-w-0 items-center gap-3 text-xl leading-tight font-extrabold tracking-tight text-brand-ink sm:text-2xl lg:max-w-[36%]">
                @if($school->logo_design)
                    @include('public.school-logo-design')
                @elseif($school->logo_path)
                    <span x-data="{ failed: false }">
                        <img class="h-12 max-w-full object-contain object-left sm:max-w-60" src="{{ route('student.logo', $school->slug) }}"
                            alt="{{ $school->name }}" fetchpriority="high" x-show="!failed" x-on:error="failed = true">
                        <span x-cloak x-show="failed">{{ $school->name }}</span>
                    </span>
                @else
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand text-(--brand-foreground)">
                        <x-heroicon-o-academic-cap class="size-7" aria-hidden="true" />
                    </span>
                    {{ $school->name }}
                @endif
            </a>
            <nav aria-label="Conheça a escola" class="hidden shrink-0 gap-7 text-sm font-semibold text-slate-600 lg:flex">
                <a class="hover:text-brand-ink" href="#cursos">Cursos</a>
                @if($courses->isNotEmpty())
                    <a class="hover:text-brand-ink" href="#como-funciona">Como funciona</a>
                @endif
                @if($certificatePreview)
                    <a class="hover:text-brand-ink" href="#certificado">Certificado</a>
                @endif
                @if($school->faq !== [])
                    <a class="hover:text-brand-ink" href="#duvidas">Dúvidas</a>
                @endif
            </nav>
            <a href="{{ $loginUrl }}" class="inline-flex min-h-11 shrink-0 items-center gap-2 rounded-xl border border-slate-300 px-3 text-sm font-semibold hover:bg-slate-50 sm:px-4">
                <span class="max-sm:sr-only">Entrar como aluno</span><span class="sm:hidden" aria-hidden="true">Já sou aluno</span>
                <x-heroicon-m-arrow-up-right class="size-4" aria-hidden="true" />
            </a>
        </div>
    </header>
    <main>
        @if($search === '' && $courses->onFirstPage())
            <section class="page-width grid items-center gap-9 pt-10 pb-14 md:grid-cols-2 md:gap-12 md:py-16 lg:gap-18 lg:py-20">
                <div>
                    <p class="eyebrow">Cursos online</p>
                    <h1 class="text-[clamp(2.4rem,11vw,4.5rem)] leading-[1.05] font-extrabold tracking-[-.055em] text-balance md:text-[clamp(2.4rem,5.2vw,4.5rem)]">
                        @if(filled($page['title'] ?? null) && $page['title'] !== \App\Services\PageTextDefaults::SCHOOL['title'])
                            {{ $page['title'] }}
                        @else
                            Aprenda no<br class="hidden lg:block"> seu ritmo, <span class="text-brand-ink lg:block">de onde estiver.</span>
                        @endif
                    </h1>
                    <p class="mt-6 max-w-lg text-lg leading-relaxed whitespace-pre-line text-slate-600 lg:text-xl">{{ $description }}</p>
                    <div class="mt-8 flex flex-wrap items-center gap-x-6 gap-y-2">
                        @if($courses->isNotEmpty())
                            <a href="#cursos" class="button-primary max-sm:w-full">
                                {{ $courses->total() === 1 ? 'Ver curso disponível' : 'Explorar cursos' }} <x-heroicon-m-arrow-right class="size-5" aria-hidden="true" />
                            </a>
                            <a href="#como-funciona" class="inline-flex min-h-11 items-center justify-center gap-2 font-semibold hover:text-brand-ink max-sm:w-full">
                                Como funciona <x-heroicon-m-arrow-down class="size-4" aria-hidden="true" />
                            </a>
                        @else
                            <a href="{{ $loginUrl }}" class="button-primary">Entrar como aluno <x-heroicon-m-arrow-right class="size-5" /></a>
                        @endif
                    </div>
                </div>
                <div class="relative ml-4 md:ml-0">
                    <img src="{{ $banner }}" alt="" fetchpriority="high" width="1376" height="1152"
                        class="aspect-[6/5] w-full rounded-3xl rounded-tr-[24%] object-cover md:aspect-square lg:aspect-[6/5]">
                    <div class="absolute -bottom-4 -left-4 flex items-center gap-3 rounded-2xl bg-white p-3 pr-5 shadow-xl shadow-slate-950/15 sm:bottom-7 md:-left-7 md:p-4 md:pr-6">
                        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand/7 text-brand-ink">
                            <x-heroicon-o-device-phone-mobile class="size-7" aria-hidden="true" />
                        </span>
                        <p class="text-sm text-slate-600"><strong class="block text-lg font-bold tracking-tight text-slate-950">Acesso online</strong>No celular ou computador</p>
                    </div>
                </div>
            </section>
            @if(!empty($page['highlights']))
                <ul class="page-width flex flex-wrap gap-7 pb-12 lg:pb-16">
                    @foreach($page['highlights'] as $highlight)
                        <li class="flex min-w-0 flex-1 basis-64 gap-3">
                            <x-heroicon-o-check-circle class="size-7 shrink-0 text-brand-ink" aria-hidden="true" />
                            <div>
                                <h3 class="text-lg font-bold tracking-tight">{{ $highlight['title'] }}</h3>
                                <p class="mt-1 leading-relaxed text-slate-600">{{ $highlight['description'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        @else
            <h1 class="sr-only">Cursos da {{ $school->name }}</h1>
        @endif

        @include('public.school-catalog')
        @include('public.school-info')
    </main>
    <div class="page-width pb-14">
        @include('public.course-legal-footer')
    </div>
    @include('public.whatsapp-button', ['preview' => false, 'memberStudy' => false, 'page' => 'school'])
    @include('public.school-tracking')
</body>
</html>
