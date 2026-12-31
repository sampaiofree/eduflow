import assert from 'node:assert/strict';
import test from 'node:test';
import { setImmediate as settled } from 'node:timers/promises';
import { initializePixCheckout } from '../../resources/js/pix-checkout.js';

const payment = {
    school: 'Escola de Teste', course: 'Fotografia', plan: 'Completo', recipient: 'ESCOLA',
    code: 'codigo-de-teste', qr: 'data:image/png;base64,AAAA', amount: 'R$ 89,95', hasAmount: true,
    whatsapp: 'https://wa.me/5511999999999?text=comprovante',
};

function checkout(t, respond = () => Response.json(payment)) {
    const requests = [], tracking = [], pixel = [], copied = [];
    const fields = {};
    function element() {
        return {
            on: {},
            addEventListener(name, callback) { this.on[name] = callback; },
            focus() { this.focused = true; },
            select() { this.selected = true; },
            removeAttribute(name) { delete this[name]; },
        };
    }
    const dialog = {
        ...element(),
        querySelector(selector) {
            const key = selector.slice('[data-pix-'.length, -1);
            return fields[key] ??= element();
        },
        showModal() { this.open = true; },
        close() { this.open = false; this.on.close(); },
    };
    const document = {
        ...element(),
        querySelector: () => dialog,
        documentElement: { classList: { add() {}, remove() {} } },
        dispatchEvent(event) { pixel.push([event.type, event.detail]); },
    };
    const history = {
        state: { courseNavigation: 'planos' },
        pushState(state) { this.state = state; },
        back() { this.state = {}; this.backs = (this.backs ?? 0) + 1; },
    };
    const window = { ...element(), matchMedia: () => ({ matches: false }) };
    const globals = {
        document, window, history,
        navigator: { clipboard: { writeText: async text => copied.push(text) } },
        fetch: async (url, options) => {
            requests.push({ url, ...options });
            return respond(url);
        },
    };
    for (const [name, value] of Object.entries(globals)) {
        const original = Object.getOwnPropertyDescriptor(globalThis, name);
        Object.defineProperty(globalThis, name, { configurable: true, value });
        t.after(() => original ? Object.defineProperty(globalThis, name, original) : delete globalThis[name]);
    }
    initializePixCheckout({ record: (...args) => tracking.push(args) });
    function open(id = 7) {
        const button = { ...element(), dataset: { pixUrl: '/pix/' + id, subject: String(id) } };
        document.on.click({ target: { closest: () => button }, isTrusted: true });
        return button;
    }
    return { open, dialog, fields, requests, tracking, pixel, copied };
}

test('Pix opens on demand, records one checkout and copies the original code without navigating away', async t => {
    const { open, dialog, fields, requests, tracking, pixel, copied } = checkout(t);
    assert.equal(requests.length, 0);
    const trigger = open();
    open();
    await settled();
    assert.equal(dialog.open, true);
    assert.equal(requests.length, 1);
    assert.equal(requests[0].url, '/pix/7');
    assert.equal(requests[0].cache, 'no-store');
    assert.equal(fields.amount.textContent, 'R$ 89,95');
    assert.equal(fields['enter-amount'].hidden, true);
    assert.equal(fields.qr.src, payment.qr);
    assert.equal(fields.whatsapp.href, payment.whatsapp);
    assert.equal(fields.scan.open, false);
    assert.deepEqual(copied, []);
    await fields.copy.on.click();
    assert.deepEqual(copied, [payment.code]);
    assert.match(fields.feedback.textContent, /copiado/);
    assert.deepEqual(tracking, [['checkout_click', 7]]);
    assert.deepEqual(pixel, [['course:checkout-confirmed', { planId: 7 }]]);
    dialog.close();
    assert.equal(trigger.focused, true);
    assert.equal(fields.code.value, '');
    assert.equal(fields.whatsapp.href, undefined);
    assert.equal(fields.qr.src, undefined);
    assert.equal(history.backs, 1);
});

test('a Pix without an amount prompts for the exact price and supports manual copy', async t => {
    const { open, fields } = checkout(t, () => Response.json({ ...payment, hasAmount: false }));
    navigator.clipboard = undefined;
    window.matchMedia = () => ({ matches: true });
    open();
    await settled();
    assert.equal(fields['enter-amount'].hidden, false);
    assert.equal(fields.value.textContent, 'R$ 89,95');
    assert.equal(fields.scan.open, true);
    await fields.copy.on.click();
    assert.equal(fields.code.hidden, false);
    assert.equal(fields.code.selected, true);
    assert.equal(fields.code.value, payment.code);
});

test('a failed Pix can be retried, while an existing enrollment prevents another payment', async t => {
    const replies = [
        new Response(null, { status: 404 }),
        Response.json({ ...payment, whatsapp: 'https://wa.me.invalid/5511?text=bad' }),
        Response.json({ ...payment, qr: 'https://invalid.test/image.png' }),
        Response.json(payment),
        new Response(null, { status: 409 }),
    ];
    const { open, fields, dialog, tracking } = checkout(t, () => replies.shift());
    open();
    for (let i = 0; i < 3; i++) {
        await settled();
        assert.equal(fields.error.hidden, false);
        assert.equal(fields.content.hidden, true);
        assert.equal(fields.retry.hidden, false);
        assert.equal(fields.code.value, '');
        assert.deepEqual(tracking, []);
        await fields.retry.on.click({ isTrusted: true });
    }
    assert.equal(fields.content.hidden, false);
    assert.deepEqual(tracking, [['checkout_click', 7]]);
    dialog.close();
    open();
    await settled();
    assert.equal(fields.retry.hidden, true);
    assert.equal(fields.content.hidden, true);
    assert.match(fields.message.textContent, /já possui/);
    assert.deepEqual(tracking, [['checkout_click', 7]]);
});

test('browser back cancels the first Pix and late responses cannot replace another plan', async t => {
    const first = Promise.withResolvers();
    const { open, fields, dialog, tracking, requests } = checkout(t, url => url === '/pix/7'
        ? first.promise : Response.json({ ...payment, code: 'outro-codigo' }));
    open();
    history.state = { courseNavigation: 'planos' };
    window.on.popstate();
    assert.equal(dialog.open, false);
    assert.equal(requests[0].signal.aborted, true);
    assert.equal(history.backs, undefined);
    open(8);
    await settled();
    first.resolve(Response.json(payment));
    await settled();
    assert.equal(fields.code.value, 'outro-codigo');
    assert.deepEqual(tracking, [['checkout_click', 8]]);
});
