export const utmKeys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];
let challenge;

function csrf(url) {
    challenge ??= fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' })
        .then(response => {
            if (!response.ok) throw new Error();
            return response.json();
        })
        .then(data => data.csrf)
        .catch(error => {
            challenge = undefined;
            throw error;
        });
    return challenge;
}

async function post(url, payload, challengeUrl, keepalive = false) {
    const response = await fetch(url, {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': await csrf(challengeUrl) },
        body: JSON.stringify(payload),
        keepalive,
    });
    if (response.status === 419) challenge = undefined;
    return response;
}

export function uuid() {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, value => value.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}

function read(key) {
    try { return sessionStorage.getItem(key); } catch { return null; }
}

function save(key, value) {
    try { sessionStorage.setItem(key, value); } catch { /* The course remains available. */ }
}

export function bindTrackingNotice(notice, config, onSaved) {
    notice?.addEventListener('click', async event => {
        const button = event.target.closest('[data-tracking-preference]');
        if (!button || button.disabled) return;
        const buttons = [...notice.querySelectorAll('button')];
        buttons.forEach(control => { control.disabled = true; });
        try {
            const response = await post(config.preference, { preference: button.dataset.trackingPreference }, config.challenge);
            if (!response.ok) throw new Error();
            await onSaved(button.dataset.trackingPreference);
        } catch {
            notice.querySelector('[data-tracking-error]').hidden = false;
            buttons.forEach(control => { control.disabled = false; });
        }
    });
}

export function initializeCourseTracking() {
    if (!document.body.dataset.courseTracking) return { payload: {}, record() {} };

    const config = JSON.parse(document.body.dataset.courseTracking);
    const notice = document.querySelector('[data-tracking-notice]');
    bindTrackingNotice(notice, config, () => {
        if (config.allowed) notice.remove();
        else location.reload();
    });

    if (!config.allowed) return { payload: {}, record() {} };

    const key = 'eduflow:tracking:' + config.school;
    const previous = JSON.parse(read(key) || '{}');
    const payload = { ...previous, session: previous.session || uuid() };
    const query = new URLSearchParams(location.search);
    for (const name of utmKeys) {
        if (query.has(name)) payload[name] = query.get(name).slice(0, 150);
    }
    save(key, JSON.stringify(payload));
    csrf(config.challenge).catch(() => {});

    for (const link of document.querySelectorAll('[data-event="checkout_click"]')) {
        const url = new URL(link.href);
        for (const name of utmKeys) {
            if (payload[name] && !url.searchParams.has(name)) url.searchParams.set(name, payload[name]);
        }
        link.href = url.href;
    }

    function record(type, subject, extra = {}) {
        post(config.events, { ...payload, configuration_token: config.configurationToken, surface: config.tab === 'apresentacao' ? 'presentation' : 'study', event_id: uuid(), event_type: type, subject, ...extra }, config.challenge, true).catch(() => {});
    }

    function page(tab) {
        record('page_view');
        if (tab === 'planos') record('plans_view');
    }

    const studyKey = 'eduflow:study:' + document.body.dataset.courseKey;
    const start = () => {
        page(config.tab);
        if (config.tab === 'apresentacao') {
            save(studyKey, 'presentation');
            record('presentation_view');
        } else if (config.presentationEnabled && read(studyKey) !== 'study') {
            save(studyKey, 'study');
            record('study_enter');
        }
        if (config.media) record(config.media === 'pdf' ? 'pdf_open' : 'video_open', config.item);
    };
    if (document.prerendering) document.addEventListener('prerenderingchange', start, { once: true });
    else start();

    document.addEventListener('course:section-changed', () => page(document.querySelector('[data-course-tab][aria-current="page"]')?.dataset.courseTab));
    const trackClick = event => {
        if (!event.isTrusted || event.defaultPrevented || (event.type === 'auxclick' && event.button !== 1)) return;
        const trigger = event.target.closest?.('[data-event]');
        if (trigger) record(trigger.dataset.event, Number(trigger.dataset.subject));
    };
    document.addEventListener('click', trackClick);
    document.addEventListener('auxclick', trackClick);
    document.addEventListener('course:certificate-event', event => {
        if (['certificate_click', 'certificate_content_view'].includes(event.detail?.type)) {
            record(event.detail.type, event.detail.id);
        }
    });

    return { payload: { ...payload, configuration_token: config.configurationToken }, record };
}

function formatWhatsApp(value) {
    const brazilianPrefix = value.startsWith('+55') ? '+55' : '';
    const localNumber = value.slice(brazilianPrefix.length);
    if (!/^[\d(). -]*$/.test(localNumber)) return value;

    const digits = localNumber.replace(/\D/g, '');
    if (digits.length > 11) return value;
    if (!digits) return brazilianPrefix;

    const prefix = brazilianPrefix ? brazilianPrefix + ' ' : '';
    const areaCode = digits.slice(0, 2);
    if (digits.length <= 2) return prefix + '(' + areaCode;

    const subscriber = digits.slice(2);
    const prefixLength = subscriber.length === 9 ? 5 : 4;
    const suffix = subscriber.slice(prefixLength);
    return prefix + '(' + areaCode + ') ' + subscriber.slice(0, prefixLength) + (suffix ? '-' + suffix : '');
}

export function initializeWhatsAppMask(input) {
    input.addEventListener('input', event => {
        if (event.isComposing) return;
        const { value, selectionStart } = input;
        const formatted = formatWhatsApp(value);
        if (formatted === value) return;

        input.value = formatted;
        if (selectionStart === null || selectionStart === value.length) return;

        let digitsBeforeCaret = value.slice(0, selectionStart).replace(/\D/g, '').length;
        let caret = 0;
        while (digitsBeforeCaret > 0 && caret < formatted.length) {
            if (/\d/.test(formatted[caret++])) digitsBeforeCaret--;
        }
        if (event.inputType === 'deleteContentForward') {
            while (caret < formatted.length && /[() -]/.test(formatted[caret])) caret++;
        }
        input.setSelectionRange(caret, caret);
    });
}

export function registrationDestination({ start_url: startUrl, unlocked }, trigger = {}) {
    if (trigger.certificatePlans) {
        return { href: trigger.certificatePlans, label: 'Ver plano selecionado' };
    }
    if (!startUrl) return null;
    const selected = trigger.return && unlocked[trigger.media] > 0;
    const video = selected ? trigger.media === 'video' : unlocked.video > 0;
    return { href: selected ? trigger.return : startUrl, label: video ? 'Assistir à aula' : 'Abrir apostila' };
}

export function initializeCourseRegistration(tracking) {
    const dialog = document.querySelector('#course-registration');
    if (!dialog) return;

    const inline = dialog.dataset.inline === 'yes';
    const form = dialog.querySelector('form');
    const close = dialog.querySelector('[data-close-registration]');
    const confirmation = dialog.querySelector('[data-registration-complete]');
    const reader = document.querySelector('[data-material-reader][data-bar-url]');
    const bar = document.querySelector('#course-bar');
    let trigger;
    let completed = false;

    async function refreshReaderBar() {
        try {
            const response = await fetch(reader.dataset.barUrl, { cache: 'no-store', credentials: 'same-origin', redirect: 'error' });
            if (!response.ok) throw new Error('Barra indisponível.');
            bar.innerHTML = await response.text();
            document.dispatchEvent(new Event('course:bar-updated'));
        } catch {
            const retry = document.createElement('button');
            retry.type = 'button';
            retry.className = 'button-secondary mx-auto px-3';
            retry.textContent = 'Atualizar barra';
            retry.addEventListener('click', refreshReaderBar, { once: true });
            bar.replaceChildren(retry);
        }
    }
    document.addEventListener('click', event => {
        const button = event.target.closest?.('[data-register]');
        if (!button || dialog.open) return;
        trigger = button;
        if (inline) {
            dialog.querySelector('#registration-title').focus();
            return;
        }
        dialog.showModal();
        document.documentElement.classList.add('overflow-hidden');
        if (dialog.dataset.preview === 'no') {
            tracking.record('registration_open');
            csrf(dialog.dataset.challenge).catch(() => {});
        }
    });
    close?.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => {
        if (close.disabled) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        document.documentElement.classList.remove('overflow-hidden');
        if (completed && reader) reader.querySelector('header a')?.focus({ preventScroll: true });
        else if (completed && dialog.dataset.studyUrl) location.assign(dialog.dataset.studyUrl);
        else if (completed) location.reload();
        else trigger?.focus({ preventScroll: true });
    });

    if (inline && dialog.dataset.preview === 'no' && 'IntersectionObserver' in window) {
        const observer = new IntersectionObserver(entries => {
            if (!entries.some(entry => entry.isIntersecting)) return;
            tracking.record('registration_open');
            observer.disconnect();
        });
        observer.observe(dialog);
    }

    if (!form || dialog.dataset.preview === 'yes') return;
    initializeWhatsAppMask(form.elements.whatsapp);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const submit = form.querySelector('[type="submit"]');
        if (submit.disabled) return;
        const errorMessage = form.querySelector('[data-registration-error]');
        errorMessage.hidden = true;
        for (const error of form.querySelectorAll('[data-error]')) {
            error.hidden = true;
            form.elements[error.dataset.error].removeAttribute('aria-invalid');
        }
        const data = new FormData(form);
        submit.disabled = true;
        submit.querySelector('[data-submit-label]').hidden = true;
        submit.querySelector('[data-submitting]').hidden = false;
        if (close) close.disabled = true;
        form.setAttribute('aria-busy', 'true');
        try {
            const response = await post(dialog.dataset.submit, {
                ...tracking.payload,
                name: data.get('name'),
                whatsapp: data.get('whatsapp'),
                commercial_contact_allowed: data.has('commercial_contact_allowed'),
            }, dialog.dataset.challenge);
            if (response.status === 422) {
                const { errors } = await response.json();
                let first;
                for (const error of form.querySelectorAll('[data-error]')) {
                    const field = form.elements[error.dataset.error];
                    const message = errors[error.dataset.error]?.[0];
                    if (!message) continue;
                    error.textContent = message;
                    error.hidden = false;
                    field.setAttribute('aria-invalid', 'true');
                    first ??= field;
                }
                if (!first) throw new Error();
                first.focus();
                return;
            }
            if (!response.ok) throw new Error();

            const result = await response.json();
            const { message, unlocked } = result;
            confirmation.querySelector('[data-registration-message]').textContent = message;
            for (const item of confirmation.querySelectorAll('[data-unlocked]')) {
                const count = unlocked[item.dataset.unlocked];
                item.hidden = !count;
                item.querySelector('span').textContent = count + ' ' + (count === 1 ? item.dataset.singular : item.dataset.plural);
            }
            const materials = confirmation.querySelector('[data-open-materials]');
            const destination = registrationDestination(result, trigger?.dataset);
            if (reader && bar) {
                materials.href = location.href;
                materials.textContent = 'Continuar lendo';
                materials.hidden = false;
                materials.addEventListener('click', event => {
                    event.preventDefault();
                    dialog.close();
                }, { once: true });
                refreshReaderBar();
            } else if (destination) {
                materials.href = destination.href;
                materials.textContent = destination.label;
                materials.hidden = false;
                if (trigger?.dataset.certificatePlans) confirmation.querySelector('[data-registration-plans]')?.remove();
            }

            completed = true;
            const title = dialog.querySelector('#registration-title');
            title.textContent = 'Cadastro concluído!';
            dialog.querySelector('[data-registration-description]').hidden = true;
            form.hidden = true;
            confirmation.hidden = false;
            dialog.scrollTop = 0;
            title.focus();
        } catch {
            errorMessage.textContent = 'Não foi possível concluir o cadastro. Tente novamente.';
            errorMessage.hidden = false;
        } finally {
            submit.disabled = false;
            submit.querySelector('[data-submit-label]').hidden = false;
            submit.querySelector('[data-submitting]').hidden = true;
            if (close) close.disabled = false;
            form.removeAttribute('aria-busy');
        }
    });
}
