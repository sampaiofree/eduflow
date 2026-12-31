@extends('public.student-layout', ['authenticated' => true])

@section('content')
    <div class="grid gap-6">
        <header class="student-welcome">
            <span class="student-welcome-icon" aria-hidden="true"><i data-lucide="user-round"></i></span>
            <div class="grid gap-2">
                <h1 class="text-2xl font-extrabold sm:text-3xl">{{ filled($firstName) ? 'Olá, '.$firstName.'!' : 'Bem-vindo à sua área de estudos' }}</h1>
                <p class="text-slate-600">Aqui estão os seus cursos adquiridos. Escolha um curso para continuar seus estudos.</p>
            </div>
        </header>

        <section class="grid gap-3" aria-labelledby="courses-title">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="courses-title" class="text-xl font-bold">Meus Cursos</h2>
                <p class="text-sm text-slate-600">{{ $courses->count() }} {{ $courses->count() === 1 ? 'curso disponível' : 'cursos disponíveis' }}</p>
            </div>
            @if($courses->isEmpty())
                <div class="student-panel grid gap-2">
                    <p class="font-semibold">Você ainda não tem cursos disponíveis nesta escola.</p>
                    @if($school->supportWhatsapp())
                        <p class="text-sm text-slate-600">Se precisar de orientação sobre sua matrícula, use Ajuda no cabeçalho.</p>
                    @endif
                </div>
            @else
                <ul class="grid gap-5 md:grid-cols-2">
                    @foreach($courses as $course)
                        <li class="min-w-0">
                            <a class="student-course-card group" aria-label="Estudar agora: {{ $course->title }}" href="{{ route('student.study.course', ['studentSchool' => $school->slug, 'course' => $course->slug]) }}">
                                <div class="student-course-cover" x-data="{ failed: false }">
                                    @if($course->coverDesign())
                                        @include('public.cover-design', ['design' => $course->coverDesign(), 'coverTitle' => $course->title, 'coverSummary' => \App\Services\CourseCover::summary($course->cover_lessons, $course->cover_modules)])
                                    @else
                                        <div class="student-cover-fallback" aria-hidden="true"><i data-lucide="book-open" class="size-10"></i><span>{{ $course->title }}</span></div>
                                        <img class="absolute inset-0 size-full object-cover" src="{{ route('public.asset', ['school' => $school->slug, 'course' => $course->slug, 'kind' => 'cover', 'id' => 0]) }}" alt="" loading="lazy" x-show="!failed" x-on:error="failed = true">
                                    @endif
                                </div>
                                <div class="grid flex-1 content-between gap-4 p-4 sm:p-5">
                                    <div class="grid gap-2">
                                        <h3 class="text-lg font-extrabold leading-snug">{{ $course->title }}</h3>
                                        <div class="flex flex-wrap gap-2">
                                            @foreach(($acquiredPlans->get($course->id) ?? collect())->pluck('plan')->filter()->unique('id') as $acquiredPlan)
                                                <span class="student-plan-badge"><i data-lucide="circle-check" aria-hidden="true"></i>{{ $acquiredPlan->name }}</span>
                                            @endforeach
                                        </div>
                                    </div>
                                    <span class="student-study-button"><i data-lucide="circle-play" aria-hidden="true"></i> Estudar agora <i data-lucide="chevron-right" class="ml-auto" aria-hidden="true"></i></span>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if($issuedCertificates->isNotEmpty())
            <section class="grid gap-3" aria-labelledby="issued-title">
                <h2 id="issued-title" class="text-xl font-bold">Certificados emitidos</h2>
                <ul class="grid gap-5 md:grid-cols-2">
                    @foreach($issuedCertificates as $issuedCertificate)
                        <li class="min-w-0">
                            <a class="student-panel flex h-full items-start gap-4 hover:border-brand-ink" href="{{ route('student.certificates.show', ['studentSchool' => $school->slug, 'issuedCertificate' => $issuedCertificate->id]) }}">
                                <span class="content-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="5"/><path d="m8 12-2 9 6-3 6 3-2-9"/></svg></span>
                                <span class="grid min-w-0 flex-1 gap-2">
                                    <span class="font-bold">{{ $issuedCertificate->certificate_title_snapshot }}</span>
                                    @if($issuedCertificate->course_title_snapshot !== $issuedCertificate->certificate_title_snapshot)
                                        <span class="text-sm text-slate-600">{{ $issuedCertificate->course_title_snapshot }}</span>
                                    @endif
                                    <span class="text-sm text-slate-600">Emitido em {{ $issuedCertificate->issued_at->timezone(config('app.timezone'))->format('d/m/Y') }}</span>
                                    @if($issuedCertificate->status === 'disabled')
                                        <span class="text-sm font-medium text-slate-600">Desativado — download indisponível</span>
                                        <span class="text-sm font-bold text-brand-ink">Ver detalhes <span aria-hidden="true">→</span></span>
                                    @else
                                        <span class="text-sm font-bold text-brand-ink">Ver certificado <span aria-hidden="true">→</span></span>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
