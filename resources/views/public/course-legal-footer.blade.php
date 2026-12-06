<footer class="mt-10 grid gap-2 border-t border-slate-200 pt-5 text-xs leading-relaxed text-slate-500">
        @if(filled($school->legal_info))<p class="whitespace-pre-line">{{ $school->legal_info }}</p>@endif
        @if(filled($school->footer_notice))<p class="whitespace-pre-line">{{ $school->footer_notice }}</p>@endif
        <div class="flex flex-wrap gap-4">
            <a class="underline underline-offset-4" href="{{ $school->effectiveTermsUrl() }}" target="_blank" rel="noopener noreferrer">Termos</a>
            <a class="underline underline-offset-4" href="{{ $school->effectivePrivacyUrl() }}" target="_blank" rel="noopener noreferrer">Privacidade</a>
        </div>
    </footer>
