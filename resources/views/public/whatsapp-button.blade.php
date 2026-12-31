@if(!$preview && !$memberStudy && ($button = $school->whatsappButtonFor($page)))
    <a class="whatsapp-button" href="{{ $button['url'] }}" target="_blank" rel="noopener noreferrer"
        style="animation-delay: {{ $button['delay'] }}s"
        aria-label="Falar com {{ $school->name }} pelo WhatsApp (abre em nova aba)" title="Atendimento pelo WhatsApp">
        <svg aria-hidden="true" viewBox="0 0 32 32" class="size-8">
            <path fill="none" stroke="currentColor" stroke-width="2.3" d="M5.1 22.4a12.7 12.7 0 1 1 4.6 4.6L3.3 28.7Z"/>
            <path fill="currentColor" d="M11.4 9.1c-.6 0-1 .3-1.4.8-.7.8-1.2 1.9-1 3.2.4 3.4 5.1 8.4 9.5 9.6 1.9.5 3.8-.2 4.4-1.7.2-.5.4-1.5.1-1.8l-3.8-1.9c-.4-.2-.7-.1-1 .3l-1.3 1.6c-.2.3-.5.3-.8.1a11.2 11.2 0 0 1-4-3.9c-.2-.3-.1-.5.1-.8l1.1-1.3c.2-.3.3-.6.1-1l-1.1-2.7c-.2-.5-.5-.5-.9-.5Z"/>
        </svg>
    </a>
@endif
