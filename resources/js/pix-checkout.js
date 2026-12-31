async function loadPayment(url, signal) {
    const response = await fetch(url, {
        signal, cache: 'no-store', mode: 'same-origin', redirect: 'error',
        headers: { Accept: 'application/json' },
    });
    if (!response.ok) throw response;
    const payment = await response.json();
    const fields = ['school', 'course', 'plan', 'recipient', 'amount', 'code', 'qr', 'whatsapp'];
    if (!fields.every(key => typeof payment[key] === 'string' && payment[key].trim())
        || typeof payment.hasAmount !== 'boolean'
        || !/^data:image\/png;base64,[A-Za-z0-9+/]+=*$/.test(payment.qr)
        || !/^https:\/\/wa\.me\/\d+\?text=/.test(payment.whatsapp)) {
        throw new Error('Dados de pagamento inválidos');
    }
    return payment;
}

export function initializePixCheckout(tracking) {
    const dialog = document.querySelector('[data-pix-dialog]');
    if (!dialog) return;

    const field = name => dialog.querySelector(`[data-pix-${name}]`);
    const code = field('code');
    let trigger, request;

    function clearPayment() {
        request?.abort();
        request = null;
        field('content').hidden = true;
        field('error').hidden = true;
        field('loading').hidden = false;
        field('qr').removeAttribute('src');
        field('whatsapp').removeAttribute('href');
        code.value = '';
        code.hidden = true;
        field('feedback').textContent = '';
        field('body').scrollTop = 0;
    }

    async function showPayment(event) {
        clearPayment();
        const current = request = new AbortController();
        const timeout = setTimeout(() => current.abort(), 15000);
        let data;
        try {
            data = await loadPayment(trigger.dataset.pixUrl, current.signal);
        } catch (error) {
            if (request === current && dialog.open) {
                const enrolled = error.status === 409;
                field('loading').hidden = true;
                field('error').hidden = false;
                field('message').textContent = enrolled
                    ? 'Você já possui este plano. Acesse a área do aluno para estudar.'
                    : 'Não foi possível carregar o Pix. Tente novamente ou fale com a escola.';
                field('retry').hidden = enrolled;
                if (!enrolled) field('retry').focus();
            }
            return;
        } finally {
            clearTimeout(timeout);
        }
        if (request !== current || !dialog.open) return;
        for (const name of ['school', 'course', 'plan', 'amount', 'recipient']) {
            field(name).textContent = data[name];
        }
        field('enter-amount').hidden = data.hasAmount;
        field('value').textContent = data.amount;
        field('qr').src = data.qr;
        field('scan').open = window.matchMedia('(min-width: 40rem)').matches;
        field('whatsapp').href = data.whatsapp;
        code.value = data.code;
        field('loading').hidden = true;
        field('content').hidden = false;
        if (event.isTrusted) {
            const planId = Number(trigger.dataset.subject);
            tracking.record('checkout_click', planId);
            document.dispatchEvent(new CustomEvent('course:checkout-confirmed', { detail: { planId } }));
        }
    }

    document.addEventListener('click', event => {
        const button = event.target.closest?.('[data-pix-url]');
        if (!button || dialog.open || event.defaultPrevented) return;
        trigger = button;
        history.pushState({ ...history.state, pixCheckout: true }, '');
        dialog.showModal();
        document.documentElement.classList.add('overflow-hidden');
        showPayment(event);
    });
    field('retry').addEventListener('click', showPayment);
    field('copy').addEventListener('click', async () => {
        const current = request;
        try {
            await navigator.clipboard.writeText(code.value);
            if (current !== request) return;
            field('feedback').textContent = 'Código copiado. Cole no aplicativo do banco.';
            code.hidden = true;
        } catch {
            if (current !== request) return;
            field('feedback').textContent = 'Copie o código selecionado e cole no aplicativo do banco.';
            code.hidden = false;
            code.focus();
            code.select();
        }
    });
    window.addEventListener('popstate', () => {
        if (dialog.open) dialog.close();
    });
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        clearPayment();
        document.documentElement.classList.remove('overflow-hidden');
        if (history.state?.pixCheckout) history.back();
        trigger?.focus({ preventScroll: true });
    });
}
