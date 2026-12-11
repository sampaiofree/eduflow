@extends('public.student-layout', ['authenticated' => true])

@section('content')
    <div class="grid gap-6">
        <header class="grid gap-2">
            <h1 class="text-2xl font-extrabold sm:text-3xl">{{ filled($firstName) ? 'Olá, '.$firstName.'!' : 'Bem-vindo à sua área de estudos' }}</h1>
            <p class="text-slate-600">Escolha um curso para estudar.</p>
        </header>

        <section class="grid gap-3" aria-labelledby="courses-title">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="courses-title" class="text-xl font-bold">Meus Cursos</h2>
                <p class="text-sm text-slate-600">{{ $courses->count() }} {{ $courses->count() === 1 ? 'curso disponível' : 'cursos disponíveis' }}</p>
            </div>
            @if($courses->isEmpty())
                <div class="student-panel grid gap-2">
                    <p class="font-semibold">Você ainda não tem cursos disponíveis nesta escola.</p>
                    @if($school->whatsapp)
                        <p class="text-sm text-slate-600">Se precisar de orientação sobre sua matrícula, use Ajuda no cabeçalho.</p>
                    @endif
                </div>
            @else
                <ul class="grid gap-3 md:grid-cols-2">
                    @foreach($courses as $course)
                        <li class="min-w-0">
                            <a class="student-panel group flex h-full gap-4 transition hover:border-brand-ink" href="{{ route('student.study.course', ['studentSchool' => $school->slug, 'course' => $course->slug]) }}">
                                <span class="content-icon size-12" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7c-3-2-6-2-9-1v14c3-1 6-1 9 1 3-2 6-2 9-1V6c-3-1-6-1-9 1Z"/><path d="M12 7v14"/></svg>
                                </span>
                                <span class="grid min-w-0 flex-1 content-between gap-5">
                                    <span class="text-lg font-bold leading-snug">{{ $course->title }}</span>
                                    <span class="flex items-center justify-between gap-3 text-sm font-bold text-brand-ink">Acessar curso <span aria-hidden="true">→</span></span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if($issuedCertificates->isNotEmpty())
            <section class="grid gap-3" aria-labelledby="issued-title">
                <h2 id="issued-title" class="text-xl font-bold">Certificados emitidos</h2>
                <ul class="grid gap-3 md:grid-cols-2">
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
