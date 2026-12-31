<!DOCTYPE html>
<html lang="pt-BR" style="--school-primary: {{ $school->primary_color }}; --school-primary-ink: {{ $brandInk }}; --brand-foreground: {{ $primaryForeground }}; --school-cta: {{ $school->cta_color }}; --cta-foreground: {{ $ctaForeground }}; --footer-height: 0px;">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ $school->primary_color }}">
    <title>Cursos disponíveis · {{ $school->name }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-dvh flex-col bg-white text-slate-950 antialiased">
    <a href="#cursos" class="skip-link">Pular para os cursos</a>
    <header class="border-b border-slate-200">
        <div class="page-width flex flex-wrap items-center justify-between gap-4 py-4 sm:py-5">
            <a href="{{ route('public.school', $school->slug) }}" class="flex min-w-0 max-w-full items-center gap-3 text-xl leading-tight font-extrabold tracking-tight text-brand-ink sm:flex-1">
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
            <nav class="flex flex-wrap items-center gap-3 max-sm:w-full" aria-label="Acesso e ajuda">
                @include('public.support-link')
                <a href="{{ route('student.login', $school->slug) }}" class="button-primary rounded-xl max-sm:grow">
                    <x-heroicon-o-arrow-right-end-on-rectangle class="size-5 shrink-0" aria-hidden="true" />
                    Entrar como aluno
                </a>
            </nav>
        </div>
    </header>
    <main id="cursos" class="grow">
        <div class="sales-intro">
            <div class="page-width flex flex-col gap-5 pt-8 pb-6 sm:pt-12 sm:pb-9 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h1 class="text-3xl font-extrabold tracking-tight sm:text-4xl">Cursos disponíveis</h1>
                    @if($courses->isNotEmpty())
                        <p class="mt-2 text-slate-600">Escolha um curso para ver os detalhes.</p>
                    @endif
                </div>
                @if($courses->total() || $search !== '')
                    <form role="search" method="GET" action="{{ route('public.school', $school->slug) }}" class="flex gap-2 lg:w-108">
                        <label class="relative min-w-0 grow">
                            <span class="sr-only">Buscar pelo nome do curso</span>
                            <x-heroicon-o-magnifying-glass class="pointer-events-none absolute top-3.5 left-3.5 size-5 text-slate-500" aria-hidden="true" />
                            <input type="search" name="q" value="{{ $search }}" maxlength="255" placeholder="Nome do curso" class="h-12 w-full rounded-xl border border-slate-300 bg-white pr-3 pl-11 text-base placeholder:text-slate-500">
                        </label>
                        <button type="submit" class="min-h-12 rounded-xl bg-brand px-5 font-bold text-(--brand-foreground) hover:brightness-95">Buscar</button>
                    </form>
                @endif
            </div>
        </div>
        <div class="page-width">
            @if($search !== '' && $courses->isNotEmpty())
                <div class="mb-5 flex flex-wrap items-center justify-between gap-x-4">
                    <p>{{ $courses->total() }} {{ $courses->total() === 1 ? 'curso encontrado' : 'cursos encontrados' }} para <strong>“{{ $search }}”</strong></p>
                    <a class="student-secondary underline underline-offset-4" href="{{ route('public.school', $school->slug) }}">Ver todos os cursos</a>
                </div>
            @endif
            @if($courses->isNotEmpty())
                <ul class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach($courses as $course)
                        @php($summary = \App\Services\CourseCover::summary($course->cover_lessons, $course->cover_modules))
                        <li class="min-w-0">
                            <a href="{{ route('public.course', [$school->slug, $course->slug]) }}" class="student-course-card group">
                                @if($course->coverDesign())
                                    @include('public.cover-design', ['design' => $course->coverDesign(), 'coverTitle' => $course->title, 'coverSummary' => ''])
                                @else
                                    <div class="relative aspect-video overflow-hidden bg-brand/10" x-data="{ failed: false }">
                                        <div class="grid size-full place-items-center text-brand-ink" aria-hidden="true">
                                            <x-heroicon-o-book-open class="size-14" />
                                        </div>
                                        <img class="absolute inset-0 size-full object-cover" src="{{ route('public.asset', [$school->slug, $course->slug, 'cover', 0]) }}"
                                            alt="" loading="{{ $loop->first ? 'eager' : 'lazy' }}" x-show="!failed" x-on:error="failed = true">
                                    </div>
                                @endif
                                <div class="flex grow flex-col gap-4 p-5">
                                    <div class="grow">
                                        <h2 class="text-xl leading-snug font-bold tracking-tight">{{ $course->title }}</h2>
                                        @if($summary !== '')
                                            <p class="mt-2 text-sm font-medium text-slate-600">{{ $summary }}</p>
                                        @endif
                                    </div>
                                    <span class="flex min-h-11 items-center justify-between gap-2 border-t border-slate-200 pt-3 font-bold text-brand-ink group-hover:underline group-hover:underline-offset-4">
                                        Ver curso <x-heroicon-m-arrow-right class="size-5 motion-safe:transition-transform motion-safe:group-hover:translate-x-1" aria-hidden="true" />
                                    </span>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
                @if($courses->hasPages())
                    <nav aria-label="Páginas de cursos" class="mt-8 flex flex-wrap items-center justify-center gap-3 sm:gap-5">
                        @if($courses->previousPageUrl())
                            <a href="{{ $courses->previousPageUrl() }}" rel="prev" class="button-secondary">
                                <x-heroicon-m-chevron-left class="size-4" aria-hidden="true" /> Anterior
                            </a>
                        @endif
                        <span class="text-sm font-medium text-slate-700">Página {{ $courses->currentPage() }} de {{ $courses->lastPage() }}</span>
                        @if($courses->nextPageUrl())
                            <a href="{{ $courses->nextPageUrl() }}" rel="next" class="button-secondary">
                                Próxima <x-heroicon-m-chevron-right class="size-4" aria-hidden="true" />
                            </a>
                        @endif
                    </nav>
                @endif
            @else
                <div class="grid justify-items-center gap-3 rounded-2xl border border-slate-200 bg-slate-50 px-5 py-12 text-center">
                    @if($courses->total())
                        <x-heroicon-o-book-open class="size-9 text-brand-ink" aria-hidden="true" />
                        <p class="text-lg font-semibold">Não há cursos nesta página.</p>
                        <a class="button-secondary bg-white" href="{{ $courses->url(1) }}">Voltar à primeira página</a>
                    @elseif($search !== '')
                        <x-heroicon-o-magnifying-glass class="size-9 text-brand-ink" aria-hidden="true" />
                        <p class="text-lg font-semibold">Nenhum curso encontrado para “{{ $search }}”.</p>
                        <a class="button-secondary bg-white" href="{{ route('public.school', $school->slug) }}">Ver todos os cursos</a>
                    @else
                        <x-heroicon-o-book-open class="size-9 text-brand-ink" aria-hidden="true" />
                        <p class="text-lg font-semibold">Nenhum curso disponível no momento.</p>
                    @endif
                </div>
            @endif
        </div>
    </main>
    <div class="page-width pb-8">
        @include('public.course-legal-footer')
    </div>
</body>
</html>
