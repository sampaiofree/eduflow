@foreach(['front' => 'Frente', 'back' => 'Verso'] as $side => $label)
    @continue($side === 'back' && ! ($isIssued ? $issued->back_image_path : $template->template_back_path))
    <figure class="grid min-w-0 gap-3" x-data="{ failed: false }">
        <figcaption class="font-semibold">{{ $label }}</figcaption>
        <a class="block" href="{{ route($isIssued ? 'student.certificates.image' : 'student.study.certificates.preview', $parameters + ['side' => $side]) }}" target="_blank" rel="noopener noreferrer" aria-label="Ampliar {{ strtolower($label) }} do certificado (abre em outra aba)">
            <img class="h-auto w-full rounded-lg border border-slate-200 bg-slate-50"
                src="{{ route($isIssued ? 'student.certificates.image' : 'student.study.certificates.preview', $parameters + ['side' => $side]) }}"
                alt="{{ $isIssued ? $label.' do certificado emitido' : 'Prévia da '.strtolower($label).' do certificado' }}"
                @if($side === 'back') loading="lazy" @endif
                x-on:error="failed = true">
        </a>
        <p x-cloak x-show="failed" class="text-sm text-slate-600" role="status">Não foi possível carregar a imagem. <a href="{{ url()->current() }}" class="font-semibold text-brand-ink underline">Tentar novamente</a>.</p>
        @if($isIssued)
            <a class="{{ $side === 'front' ? 'student-primary' : 'student-secondary border border-slate-300' }}" href="{{ route('student.certificates.download', $parameters + ['side' => $side]) }}">Baixar {{ strtolower($label) }} <span class="font-normal">(PNG)</span></a>
        @endif
    </figure>
@endforeach
