@php
    $inline = $inline ?? false;
    $registrationElement = $inline ? 'section' : 'dialog';
@endphp
<{{ $registrationElement }} id="course-registration" aria-labelledby="registration-title"
    data-inline="{{ $inline ? 'yes' : 'no' }}" @if($presentation ?? false) data-study-url="{{ $studyUrl }}" @endif
    data-preview="{{ $preview ? 'yes' : 'no' }}" data-submit="{{ route('public.registration.store', [$school->slug, $course->slug]) }}"
    data-challenge="{{ route('public.registration.challenge', [$school->slug, $course->slug]) }}"
    @class(['scroll-mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm' => $inline, 'fixed inset-x-0 bottom-0 top-auto m-0 mx-auto max-h-[90dvh] w-full max-w-md overflow-y-auto rounded-t-3xl bg-white p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] backdrop:bg-slate-900/60 sm:inset-y-0 sm:my-auto sm:rounded-3xl' => !$inline])>
    <div class="flex items-start justify-between gap-3">
        <h2 class="text-xl font-bold" id="registration-title" tabindex="-1" @unless($inline) autofocus @endunless>{{ ($presentation ?? false) ? 'Inscreva-se gratuitamente' : $course->conversionText('title') }}</h2>
        @unless($inline)<button type="button" data-close-registration aria-label="Fechar cadastro" class="grid size-11 shrink-0 place-items-center rounded-lg focus-visible:outline-2"><i data-lucide="x" class="size-5"></i></button>@endunless
    </div>
    <p data-registration-description class="mb-4 text-sm text-slate-600">{{ ($presentation ?? false) ? 'Cadastre-se para ter acesso ao ambiente de estudos e aos materiais gratuitos disponíveis.' : $course->conversionText('description') }}</p>
    @if($preview)<p class="mb-3 text-sm">Use a opção “Após cadastro” para simular a liberação de materiais.</p>@endif
        <form><fieldset class="grid gap-3" @disabled($preview)>
            <div>
                <label for="registration-name" class="text-sm font-semibold">Nome</label>
                <input id="registration-name" name="name" autocomplete="name" required maxlength="255" aria-describedby="registration-name-error" class="mt-1 min-h-12 w-full rounded-lg border border-slate-400 px-3">
                <p id="registration-name-error" data-error="name" class="text-sm text-red-700" hidden></p>
            </div>
            <div>
                <label for="registration-phone" class="text-sm font-semibold">WhatsApp</label>
                <input id="registration-phone" name="whatsapp" type="tel" autocomplete="tel" placeholder="(62) 99999-9999" required maxlength="40" aria-describedby="registration-phone-hint registration-phone-error" class="mt-1 min-h-12 w-full rounded-lg border border-slate-400 px-3">
                <p id="registration-phone-hint" class="mt-1 text-xs text-slate-600">Inclua o DDD e 8 ou 9 dígitos. Para outro país, comece com + e o código do país.</p>
                <p id="registration-phone-error" data-error="whatsapp" class="text-sm text-red-700" hidden></p>
            </div>
            <p class="text-sm text-slate-600">Usamos seu nome e WhatsApp para cadastrar seu acesso aos materiais. <a href="{{ $school->effectivePrivacyUrl() }}" class="font-semibold underline" target="_blank" rel="noopener noreferrer">Política de privacidade</a></p>
            <label class="flex items-start gap-2 text-sm"><input name="commercial_contact_allowed" type="checkbox" class="mt-0.5 size-5 shrink-0"> Autorizo a escola a enviar ofertas pelo WhatsApp.</label>
            <p role="alert" data-registration-error class="text-sm text-red-700" hidden></p>
            <button class="button-primary w-full disabled:opacity-60" type="submit">{{ ($presentation ?? false) ? 'Quero me inscrever' : $course->conversionText('submit') }}</button>
        </fieldset></form>
    @unless($preview)
        <section data-registration-complete hidden>
            <p data-registration-message class="mb-4 text-sm text-slate-600"></p>
            <ul class="mb-4 grid gap-2 text-sm font-semibold text-slate-900">
                <li data-unlocked="pdf" data-singular="apostila liberada" data-plural="apostilas liberadas" class="flex items-center gap-2 rounded-lg bg-slate-50 p-3" hidden>
                    <i data-lucide="book-open" class="size-5 shrink-0 text-brand-ink" aria-hidden="true"></i><span></span>
                </li>
                <li data-unlocked="video" data-singular="aula liberada" data-plural="aulas liberadas" class="flex items-center gap-2 rounded-lg bg-slate-50 p-3" hidden>
                    <i data-lucide="circle-play" class="size-5 shrink-0 text-brand-ink" aria-hidden="true"></i><span></span>
                </li>
            </ul>
            <a data-open-materials data-pdf-url="{{ $url('apostilas') }}" data-video-url="{{ $url('aulas') }}" class="button-primary w-full" hidden>Ver materiais liberados</a>
        </section>
    @endunless
</{{ $registrationElement }}>
