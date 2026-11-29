@foreach($certificates as $certificate)
    <li class="flex items-start gap-2.5">
        <i data-lucide="award" class="mt-0.5 size-4 shrink-0 text-brand-ink" aria-hidden="true"></i>
        <span>Certificado {{ $certificate->title }} — <strong>{{ $certificate->hours }}h</strong></span>
    </li>
@endforeach
