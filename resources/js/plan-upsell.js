import { uuid } from './course-registration';

export function initializePlanUpsell(tracking) {
    const dialog = document.createElement('dialog');
    dialog.className = 'fixed inset-x-0 bottom-0 top-auto m-0 mx-auto max-h-[90dvh] w-full max-w-lg overflow-y-auto rounded-t-3xl bg-white p-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] backdrop:bg-slate-900/60 sm:inset-y-0 sm:my-auto sm:rounded-3xl';
    dialog.setAttribute('aria-labelledby', 'upsell-title');
    dialog.innerHTML = '<button type="button" class="float-right min-h-12 min-w-12" aria-label="Fechar oferta" data-close>×</button><p data-source class="text-sm text-slate-600"></p><h2 id="upsell-title" class="mt-4 text-xl font-bold">Que tal conhecer este plano?</h2><p data-difference class="my-4 text-2xl font-bold"></p><h3 data-target class="font-bold"></h3><ul data-benefits class="my-4 space-y-2"></ul><p data-delivery class="my-4 text-sm text-slate-600"></p><p data-total class="my-4 font-bold"></p><p data-error role="status" class="my-4 text-sm text-amber-800"></p><button type="button" data-accept class="button-primary min-h-12 w-full"></button><button type="button" data-decline class="button-secondary mt-3 min-h-12 w-full"></button>';
    document.body.append(dialog);
    const field = name => dialog.querySelector(`[data-${name}]`);
    const money = cents => (cents / 100).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    let preview = false;
    let historyEntry = false;
    function open() {
        history.pushState({ ...history.state, planUpsell: true }, '');
        historyEntry = true;
        dialog.showModal();
        document.documentElement.classList.add('overflow-hidden');
    }
    let trigger, offer, token, busy = false, finished = false, attempt, events;
    function record(type) {
        if (preview) return;
        if (!token || !attempt) return;
        events[type] ??= uuid();
        tracking.record(type, offer?.source_id, { event_id: events[type], attempt_id: attempt, offer_token: token });
    }
    function render(data) {
        offer = data.offer;
        token = data.token;
        field('accept').hidden = !offer;
        field('decline').textContent = `Continuar com o plano original`;
        if (!offer) {
            for (const name of ['source', 'difference', 'target', 'delivery', 'total']) field(name).textContent = '';
            field('benefits').replaceChildren();
            return;
        }
        field('source').textContent = `Plano escolhido: ${offer.source_name} — ${money(offer.source_price)}`;
        field('difference').textContent = `Diferença de preço: ${money(offer.difference)}`;
        field('target').textContent = `O plano ${offer.target_name} inclui:`;
        field('benefits').replaceChildren(...[...offer.benefits, ...offer.certificates].map(text => {
            const item = document.createElement('li'); item.textContent = `✓ ${text}`; return item;
        }));
        field('delivery').textContent = offer.delivery_info || '';
        field('total').textContent = `Valor total: ${money(offer.target_price)}`;
        field('accept').textContent = `Quero o ${offer.target_name} — ${money(offer.target_price)}`;
        field('decline').textContent = `Continuar com o ${offer.source_name} — ${money(offer.source_price)}`;
    }
    document.addEventListener('click', async event => {
        const link = event.target.closest?.('[data-upsell-url], [data-upsell-preview]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (busy || dialog.open) return;
        preview = !!link.dataset.upsellPreview;
        busy = true; trigger = link; finished = false; attempt = uuid(); events = {};
        try {
            if (preview) { render({ offer: JSON.parse(link.dataset.upsellPreview) }); field('error').textContent = 'Simulação: nenhum checkout será aberto.'; open(); return; }
            const response = await fetch(link.dataset.upsellUrl, { cache: 'no-store', headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (!data.offer) { finished = true; tracking.record('checkout_click', Number(link.dataset.subject));
                document.dispatchEvent(new CustomEvent('course:checkout-confirmed', { detail: { planId: Number(link.dataset.subject) } }));
                location.assign(link.href); return; }
            render(data); field('error').textContent = ''; open();
            record('upsell_view');
        } catch {
            render({ offer: null }); field('error').textContent = 'Não foi possível consultar a oferta. Você pode continuar com o plano original.'; open();
        } finally { busy = false; }
    }, true);
    window.addEventListener('popstate', () => { historyEntry = false; if (dialog.open) dialog.close(); });
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    field('close').addEventListener('click', () => { if (!busy) dialog.close(); });
    dialog.addEventListener('close', () => {
        if (!finished) record('upsell_dismiss');
        if (historyEntry) { historyEntry = false; history.back(); }
        document.documentElement.classList.remove('overflow-hidden'); trigger?.focus({ preventScroll: true });
    });
    async function choose(choice) {
        if (busy || finished) return;
        if (preview) { field('error').textContent = 'Escolha simulada. Compra desabilitada na prévia.'; return; }
        busy = true;
        field('accept').disabled = field('decline').disabled = true;
        try {
            if (!offer) { finished = true; tracking.record('checkout_click', Number(trigger.dataset.subject)); document.dispatchEvent(new CustomEvent('course:checkout-confirmed', { detail: { planId: Number(trigger.dataset.subject) } })); location.assign(trigger.href); return; }
            const challenge = await fetch(document.body.dataset.courseTracking ? JSON.parse(document.body.dataset.courseTracking).challenge : '', { cache: 'no-store' }).then(response => response.json());
            const response = await fetch(trigger.dataset.upsellUrl, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': challenge.csrf }, body: JSON.stringify({ choice, token }) });
            if (response.status === 409) {
                render(await fetch(trigger.dataset.upsellUrl, { cache: 'no-store' }).then(result => result.json()));
                field('error').textContent = 'A oferta foi atualizada. Confira as informações e escolha novamente.'; return;
            }
            if (!response.ok) throw new Error();
            const result = await response.json();
            const url = new URL(result.url);
            for (const key of ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term']) {
                const value = new URL(trigger.href).searchParams.get(key); if (value) url.searchParams.set(key, value);
            }
            finished = true;
            record(choice === 'accept' ? 'upsell_accept' : 'upsell_decline');
            tracking.record('checkout_click', result.plan_id);
            document.dispatchEvent(new CustomEvent('course:checkout-confirmed', { detail: { planId: result.plan_id } }));
            location.assign(url.href);
        } catch { field('error').textContent = 'Não foi possível confirmar. Tente novamente.'; }
        finally { busy = false; field('accept').disabled = field('decline').disabled = false; }
    }
    field('accept').addEventListener('click', () => choose('accept'));
    field('decline').addEventListener('click', () => choose('decline'));
}
