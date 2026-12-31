<div class="grid gap-4" data-certificate-layout="unico">
    @forelse($issuedCertificates as $issued)
        <article class="student-panel grid min-w-0 gap-4">
            <header class="flex items-start gap-3">
                <div class="content-icon" aria-hidden="true"><i data-lucide="award"></i></div>
                <div class="min-w-0">
                    <h2 class="text-lg leading-tight font-bold wrap-anywhere">{{ $issued->certificate_title_snapshot ?? $issued->course_title_snapshot }}</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        @if($issued->hours_snapshot){{ $issued->hours_snapshot }} {{ $issued->hours_snapshot === 1 ? 'hora' : 'horas' }} · @endif
                        Emitido @if($issued->issued_at)em {{ $issued->issued_at->timezone(config('app.timezone'))->format('d/m/Y') }}@endif
                    </p>
                </div>
            </header>
            @if($issued->status === 'disabled')
                <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-950">Certificado desativado. As imagens e os downloads estão indisponíveis. Fale com a escola para saber mais.</p>
            @elseif($certificateEnrollment && $issued->hours_snapshot && $certificateEnrollment->certificate_hours > $issued->hours_snapshot)
                <p class="text-sm leading-relaxed text-slate-700">Você já emitiu o certificado deste curso. Uma nova matrícula não altera a carga horária do documento emitido.</p>
            @endif
            <a href="{{ route('student.certificates.show', ['studentSchool' => $school->slug, 'issuedCertificate' => $issued->id]) }}" class="button-primary w-full sm:w-fit">
                {{ $issued->status === 'disabled' ? 'Consultar detalhes' : 'Visualizar certificado' }}
            </a>
        </article>
    @empty
        <article class="student-panel grid min-w-0 gap-4">
            <header class="flex items-start gap-3">
                <div class="content-icon" aria-hidden="true"><i data-lucide="award"></i></div>
                <div class="min-w-0">
                    <h2 class="font-bold wrap-anywhere">{{ $course->effectiveCertificateTitle() }}</h2>
                    @if($certificateEnrollment)
                        <p class="mt-1 text-2xl font-extrabold tracking-tight text-brand-ink">{{ $certificateEnrollment->certificate_hours }} {{ $certificateEnrollment->certificate_hours === 1 ? 'hora' : 'horas' }}</p>
                    @endif
                </div>
            </header>
            @if($certificateEnrollment)
                @if($canIssueCertificate)
                    <p class="text-sm leading-relaxed text-slate-700">Você pode emitir um único certificado para este curso. Usamos a maior carga horária entre suas matrículas ativas.</p>
                    <p class="rounded-xl bg-brand/5 p-3 text-sm leading-relaxed text-brand-ink">Na próxima tela, confira seu nome, as datas e a prévia antes de confirmar a emissão.</p>
                    <a href="{{ route('student.study.certificates.conference', ['studentSchool' => $school->slug, 'course' => $course->slug]) }}" class="button-primary w-full sm:w-fit">Gerar certificado <i data-lucide="arrow-right" class="size-4" aria-hidden="true"></i></a>
                @else
                    <p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-950">Emissão temporariamente indisponível. Entre em contato com a escola para solicitar ajuda.</p>
                @endif
            @elseif($plans->whereNotIn('id', $memberPlanIds)->whereIn('id', $certificatePlans->pluck('id'))->isNotEmpty())
                <p class="text-sm text-slate-700">Disponível em outro plano. Sua matrícula atual não inclui certificado.</p>
                <a href="{{ $url('planos') }}" class="button-primary w-full sm:w-fit">Ver planos</a>
            @else
                <p class="text-sm text-slate-700">Sua matrícula atual não inclui certificado.</p>
            @endif
        </article>
    @endforelse
</div>
