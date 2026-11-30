@php($sideBySide = $certificateVariant === 'lado-a-lado')
<article class="certificate-card" data-certificate-layout="{{ $certificateVariant }}">
    <div @class(['grid gap-4', 'min-[380px]:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] sm:grid-cols-2 sm:gap-6' => $sideBySide])>
        @include('public.certificate-gallery', ['certificate' => $certificate, 'sideBySide' => $sideBySide])

        <div class="min-w-0">
            <div class="flex items-start gap-3">
                @unless($sideBySide)
                    <div class="content-icon" aria-hidden="true"><i data-lucide="award"></i></div>
                @endunless
                <div class="min-w-0">
                    <h2 class="text-lg leading-tight font-bold">{{ $certificate->title }}</h2>
                    <p class="mt-2 text-sm font-semibold text-brand-ink {{ $sideBySide ? 'inline-block rounded-md bg-brand/10 px-2 py-1' : '' }}">{{ $certificate->hours }} horas</p>
                </div>
            </div>
            @if(filled($certificate->description))
                <p class="mt-3 text-sm leading-relaxed whitespace-pre-line text-slate-600">{{ $certificate->description }}</p>
            @endif
        </div>
    </div>

    @php($certificatePlanUrl = $url('planos', null, ['certificado' => $certificate->id]))
    @php($certificateClass = 'button-primary mt-5 w-full'.($sideBySide ? '' : ' min-h-14 rounded-xl text-base'))
    @if($offers)
        <a href="{{ $certificatePlanUrl }}" class="{{ $certificateClass }}" data-event="certificate_click" data-subject="{{ $certificate->id }}">{{ $course->conversionText('certificate') }} <i data-lucide="arrow-right" class="size-4 shrink-0" aria-hidden="true"></i></a>
    @else
        <button type="button" class="{{ $certificateClass }}" data-register data-event="certificate_click" data-subject="{{ $certificate->id }}">{{ $course->conversionText('certificate') }} <i data-lucide="arrow-right" class="size-4 shrink-0" aria-hidden="true"></i></button>
    @endif
</article>
