import { createIcons, CirclePlay, BookOpen, Award, Check } from 'lucide';
import { uuid } from './course-registration';

export function initializePlanUpsell(tracking) {
    const dialog = document.createElement('dialog');
    dialog.id = 'plan-upsell';
    dialog.className = 'fixed inset-0 m-0 h-dvh max-h-dvh w-full max-w-none flex-col overflow-hidden border-0 bg-white p-0 text-slate-950 shadow-2xl backdrop:bg-slate-900/60 open:flex sm:m-auto sm:h-auto sm:max-h-[90dvh] sm:w-[calc(100%-1.5rem)] sm:max-w-2xl sm:rounded-3xl';
    dialog.setAttribute('aria-labelledby', 'upsell-title');
    dialog.innerHTML = `<div class="flex shrink-0 items-start justify-between gap-2 px-4 pt-[max(0.5rem,env(safe-area-inset-top))] sm:px-7 sm:pt-4">
        <p data-source class="pt-2 text-sm text-slate-600"></p>
        <button type="button" class="flex size-11 shrink-0 items-center justify-center rounded-lg text-3xl hover:bg-slate-100" aria-label="Fechar oferta" data-close>×</button>
    </div>
    <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 pb-2 sm:flex-initial sm:px-7">
    <h2 id="upsell-title" data-title class="mt-3 text-2xl leading-tight font-extrabold tracking-tight sm:text-3xl"></h2>
    <p data-subtitle class="mt-2 text-base text-slate-600 sm:text-lg">Veja a diferença entre os planos.</p>
    <div data-comparison class="my-4 grid grid-cols-2 gap-x-2 sm:gap-x-4">
        <p class="mb-2 w-fit max-w-full justify-self-center rounded-full bg-slate-200 px-3 py-1 text-center text-xs font-bold text-slate-800">Seu plano</p>
        <p class="mb-2 w-fit max-w-full justify-self-center rounded-full bg-green-700 px-3 py-1 text-center text-xs font-bold text-white">★ Recomendado</p>
        <section data-source-card class="col-start-1 row-span-4 row-start-2 grid min-w-0 grid-rows-subgrid rounded-2xl border-2 border-slate-200 bg-slate-50 px-3 sm:px-5"></section>
        <section data-target-card class="col-start-2 row-span-4 row-start-2 grid min-w-0 grid-rows-subgrid rounded-2xl border-2 border-green-600 bg-green-50 px-3 sm:px-5"></section>
    </div>
    <section data-extras class="mb-4 rounded-xl bg-green-50 px-3 py-3 text-sm text-slate-700" hidden>
        <h3 data-extras-title class="mb-2 font-semibold text-green-800"></h3>
        <ul data-benefits class="flex flex-wrap gap-x-4 gap-y-1.5"></ul>
    </section>
    <p data-delivery class="mb-3 text-center text-sm whitespace-pre-line text-slate-600 empty:hidden"></p>
    </div>
    <div class="shrink-0 border-t border-slate-200 bg-white px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))] sm:px-7 sm:pb-6">
    <p data-error role="status" class="my-3 text-sm text-amber-800 empty:hidden"></p>
    <button type="button" data-accept class="flex min-h-12 w-full items-center justify-center rounded-xl bg-green-700 px-3 py-3 text-center text-base leading-snug font-bold text-white hover:bg-green-800 disabled:opacity-60 sm:text-lg"></button>
    <button type="button" data-decline class="mt-3 flex min-h-12 w-full items-center justify-center rounded-xl border-2 border-blue-700 bg-white px-3 py-3 text-center text-base leading-snug font-bold text-blue-700 hover:bg-blue-50 disabled:opacity-60 sm:text-lg"></button>
    </div>`;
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
    function renderCard(kind) {
        const card = field(kind + '-card');
        const recommended = kind === 'target';
        const details = offer[kind + '_comparison'];
        card.replaceChildren();
        const heading = document.createElement('h3');
        heading.className = 'text-center text-lg leading-tight font-extrabold wrap-anywhere sm:text-2xl';
        heading.textContent = offer[kind + '_name'];
        const price = document.createElement('p');
        price.className = 'mt-2 text-center text-xl font-extrabold tracking-tight wrap-anywhere sm:text-3xl';
        price.textContent = money(offer[kind + '_price']);
        const header = document.createElement('div');
        header.className = 'flex flex-col justify-center py-3 sm:py-4';
        header.append(heading, price);
        card.append(header);
        const row = (icon, text) => {
            const item = document.createElement('div');
            item.className = 'flex items-start gap-2 border-t py-3 text-sm leading-snug wrap-anywhere sm:gap-3 sm:text-base ' + (recommended ? 'border-green-700/20' : 'border-slate-200');
            const symbol = document.createElement('i');
            symbol.dataset.lucide = icon;
            symbol.className = 'mt-0.5 size-5 shrink-0 ' + (recommended ? 'text-green-700' : 'text-slate-800');
            symbol.setAttribute('aria-hidden', 'true');
            const body = document.createElement('div');
            body.className = 'min-w-0';
            const label = document.createElement('p');
            label.className = 'font-semibold';
            label.textContent = text;
            body.append(label);
            item.append(symbol, body);
            card.append(item);
        };
        for (const [type, icon, singular, plural] of [['video', 'circle-play', 'videoaula', 'videoaulas'], ['pdf', 'book-open', 'apostila', 'apostilas']]) {
            const count = details.totals[type];
            row(icon, count + ' ' + (count === 1 ? singular : plural));
        }
        if (!details.certificates.length) {
            row('award', 'Sem certificado');
        } else {
            row('award', details.certificates.map(certificate => 'Certificado de ' + certificate.hours + ' horas').join(' • '));
        }
    }
    function render(data) {
        offer = data.offer;
        token = data.token;
        field('accept').hidden = !offer;
        field('comparison').hidden = !offer;
        field('subtitle').hidden = !offer;
        field('decline').textContent = 'Continuar com o plano original';
        field('title').replaceChildren();
        field('benefits').replaceChildren();
        field('extras').hidden = true;
        if (!offer) {
            field('title').textContent = 'Continue com o plano escolhido';
            field('source').textContent = '';
            field('delivery').textContent = '';
            field('source-card').replaceChildren();
            field('target-card').replaceChildren();
            return;
        }
        field('title').append('Quer trocar o ' + offer.source_name + ' pelo', document.createElement('br'), offer.target_name + ' e receber mais benefícios?');
        field('source').textContent = 'Plano escolhido: ' + offer.source_name + ' — ' + money(offer.source_price);
        renderCard('source');
        renderCard('target');
        const benefits = offer.target_comparison.benefits;
        field('extras').hidden = benefits.length === 0;
        field('extras-title').textContent = 'O plano ' + offer.target_name + ' também inclui:';
        field('benefits').replaceChildren(...benefits.map(benefit => {
            const item = document.createElement('li');
            item.className = 'flex min-w-0 items-start gap-1.5';
            const icon = document.createElement('i');
            icon.dataset.lucide = 'check';
            icon.className = 'mt-0.5 size-4 shrink-0 text-green-700';
            icon.setAttribute('aria-hidden', 'true');
            const text = document.createElement('span');
            text.className = 'min-w-0 wrap-anywhere';
            text.textContent = benefit;
            item.append(icon, text);
            return item;
        }));
        createIcons({ icons: { CirclePlay, BookOpen, Award, Check }, root: dialog });
        field('delivery').textContent = offer.delivery_info || '';
        field('accept').textContent = 'Quero o ' + offer.target_name + ' — ' + money(offer.target_price);
        field('decline').textContent = 'Quero o ' + offer.source_name + ' — ' + money(offer.source_price);
    }
    document.addEventListener('click', async event => {
        const link = event.target.closest?.('[data-upsell-url], [data-upsell-preview]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (busy || dialog.open) return;
        preview = !!link.dataset.upsellPreview;
        busy = true; trigger = link; finished = false; attempt = uuid(); events = {};
        const originalContent = [...link.childNodes];
        const originalBusy = link.getAttribute('aria-busy');
        const originalMinWidth = link.style.minWidth;
        const originalMinHeight = link.style.minHeight;
        const bounds = link.getBoundingClientRect();
        link.style.minWidth = `${bounds.width}px`;
        link.style.minHeight = `${bounds.height}px`;
        link.setAttribute('aria-busy', 'true');
        const loading = document.createElement('span');
        loading.setAttribute('role', 'status');
        loading.textContent = 'Carregando…';
        link.replaceChildren(loading);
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
        } finally {
            link.replaceChildren(...originalContent);
            link.style.minWidth = originalMinWidth;
            link.style.minHeight = originalMinHeight;
            if (originalBusy === null) link.removeAttribute('aria-busy');
            else link.setAttribute('aria-busy', originalBusy);
            busy = false;
        }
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
