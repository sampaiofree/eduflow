<aside data-tracking-notice aria-label="Preferências de rastreamento" class="page-width fixed inset-x-0 bottom-(--footer-height) z-40">
    <div class="mx-auto max-w-lg rounded-xl border border-slate-200 bg-white p-4 text-sm shadow-lg">
        <p>{{ $school->tracking_notice ?: 'Usamos rastreamento para medir o acesso aos materiais e às ofertas.' }}</p>
        <div class="mt-3 flex flex-wrap justify-end gap-2">
            @if($school->tracking_requires_consent)
                <button type="button" data-tracking-preference="no" class="button-secondary px-4">Recusar</button>
            @endif
            <button type="button" data-tracking-preference="{{ $school->tracking_requires_consent ? 'yes' : 'ack' }}" class="button-primary px-4">{{ $school->tracking_button ?: ($school->tracking_requires_consent ? 'Aceitar' : 'Entendi') }}</button>
        </div>
        <p data-tracking-error role="alert" class="text-red-700" hidden>Não foi possível salvar sua preferência. Tente novamente.</p>
    </div>
</aside>
