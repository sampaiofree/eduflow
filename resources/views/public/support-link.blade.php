@if($school->whatsapp)
    <a href="https://wa.me/{{ $school->whatsapp }}" @class(['support-link', 'support-link-on-cover' => $onCover ?? false]) aria-label="Suporte da {{ $school->name }} pelo WhatsApp" rel="noopener noreferrer">
        <i data-lucide="headset"></i><span>Suporte</span>
    </a>
@endif
