@php($sideBySide = $certificateVariant === 'lado-a-lado')
<article class="min-w-0 {{ $memberStudy ? 'student-panel' : '' }}" data-certificate-layout="{{ $certificateVariant }}">
    <header class="mb-4 flex items-start gap-3">
        @unless($sideBySide)
            <div class="content-icon" aria-hidden="true"><i data-lucide="award"></i></div>
        @endunless
        <div class="min-w-0">
            <h2 class="text-lg leading-tight font-bold">{{ $certificate->title }}</h2>
            <p class="mt-2 text-sm font-semibold text-brand-ink {{ $sideBySide ? 'inline-block rounded-md bg-brand/10 px-2 py-1' : '' }}">{{ $certificate->hours }} horas</p>
        </div>
    </header>

    <div @class(['grid gap-4', 'sm:grid-cols-2 sm:gap-6' => $sideBySide])>
        @if(! $memberStudy || $certificate->status === 'published')
            @include('public.certificate-gallery', ['certificate' => $certificate, 'sideBySide' => $sideBySide, 'prioritizeImage' => $prioritizeImage])
        @endif

        @if(filled($certificate->description))
            <p class="min-w-0 text-sm leading-relaxed whitespace-pre-line text-slate-600">{{ $certificate->description }}</p>
        @endif
    </div>

    @if(filled($certificate->requirements))
        <p class="mt-3 text-sm leading-relaxed whitespace-pre-line text-slate-600">{{ $certificate->requirements }}</p>
    @endif

    @php($certificatePlanUrl = ($presentation ?? false) ? $url('apresentacao', null, ['certificado' => $certificate->id]).'#planos' : $url('planos', null, ['certificado' => $certificate->id]))
    @php($certificateClass = 'button-primary mt-5 w-full'.($sideBySide ? '' : ' min-h-14 rounded-xl text-base'))
    @if($memberStudy)
        @if(isset($issuedCertificateIds[$certificate->id]))
            @if(in_array($certificate->id, $disabledCertificateIds, true))
                <p class="mt-5 text-sm text-slate-600">Certificado desativado. As imagens e os downloads estão indisponíveis.</p>
            @endif
            <a href="{{ route('student.certificates.show', ['studentSchool' => $school->slug, 'issuedCertificate' => $issuedCertificateIds[$certificate->id]]) }}" class="{{ $certificateClass }}">Visualizar certificado</a>
        @elseif(in_array($certificate->id, $acquiredCertificateIds, true))
            @if($canIssueCertificate($certificate))
                <a href="{{ route('student.study.certificates.conference', ['studentSchool' => $school->slug, 'course' => $course->slug, 'certificate' => $certificate->id]) }}" class="{{ $certificateClass }}">Gerar certificado</a>
            @else
                <p class="mt-5 text-sm text-slate-600">Emissão temporariamente indisponível.</p>
            @endif
        @elseif($plans->contains(fn ($plan) => $plan->status === 'active' && filled($plan->checkout_url) && $plan->certificates->contains('id', $certificate->id)))
            <p class="mt-5 text-sm text-slate-600">Disponível em outro plano.</p>
            <a href="{{ $certificatePlanUrl }}" class="{{ $certificateClass }}">Ver planos</a>
        @endif
    @elseif($offers && (!($presentation ?? false) || $plans->isNotEmpty()))
        <a href="{{ $certificatePlanUrl }}" class="{{ $certificateClass }}" data-event="certificate_click" data-subject="{{ $certificate->id }}">{{ $course->conversionText('certificate') }} <i data-lucide="arrow-right" class="size-4 shrink-0" aria-hidden="true"></i></a>
    @elseif(!($presentation ?? false))
        <button type="button" class="{{ $certificateClass }}" data-register data-event="certificate_click" data-subject="{{ $certificate->id }}">{{ $course->conversionText('certificate') }} <i data-lucide="arrow-right" class="size-4 shrink-0" aria-hidden="true"></i></button>
    @endif
</article>
