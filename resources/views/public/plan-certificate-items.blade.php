@foreach($certificates as $certificate)
    <li class="flex items-start gap-3 py-3 first:pt-0 last:pb-0">
        <i data-lucide="award" class="mt-0.5 size-7 shrink-0 text-cta-ink" aria-hidden="true"></i>
        <span class="min-w-0">
            <strong class="block font-bold text-slate-900">Certificado de {{ $certificate->hours }} horas</strong>
            <span class="block text-sm text-slate-600">{{ $certificate->title }}</span>
        </span>
    </li>
@endforeach
