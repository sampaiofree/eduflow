import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

function component(page, globals) {
    const source = readFileSync(new URL('../../resources/views/filament/' + page + '.blade.php', import.meta.url), 'utf8');
    const expression = source.match(/x-data="([^"]+)"/)[1];
    return vm.runInNewContext('(' + expression + ')', globals);
}

test('manual access copies the message privately, supports manual selection and clears it on close', async () => {
    const navigator = {};
    const panel = component('enrollment-access', { navigator });
    let selected = false, opened = false, copied;
    panel.$refs = { message: { select: () => { selected = true; } } };
    panel.$nextTick = callback => callback();
    panel.$root = { showModal: () => { opened = true; } };
    const message = 'E-mail: aluno@example.test\nSenha: exemplo';
    panel.show({ phone: '5511999991234', message, firstAccess: true });
    assert.ok(opened && panel.firstAccess);
    assert.equal(panel.whatsapp, 'https://wa.me/5511999991234');
    await panel.copy();
    assert.ok(selected && panel.manual && !panel.copied);
    navigator.clipboard = { writeText: async text => { copied = text; } };
    await panel.copy();
    assert.ok(panel.copied && !panel.manual);
    assert.equal(copied, message);
    panel.clear();
    assert.equal(panel.message, '');
    assert.equal(panel.$refs.message.value, '');
    assert.equal(panel.whatsapp, null);
});

test('testing checkout accepts HTTPS links with a query and avoids unrelated destinations', () => {
    const plan = component('pages/partner-sales', { URL, $wire: { entangle: () => null } });
    assert.equal(plan.destination, null);
    for (const link of ['https://checkout.example.test?ref=10', 'https://checkout.example.test/plano?curso=1#pagar']) {
        plan.link = link;
        assert.equal(plan.destination, new URL(link).href);
    }
    for (const link of ['texto', '/plano', 'http://example.test', 'https://nome:senha@example.test', 'javascript:alert(1)', 'https://example.test/dois nomes']) {
        plan.link = link;
        assert.equal(plan.destination, null);
    }
});

test('a shared link can be selected when copying is unavailable and success resets after retry', async () => {
    let selected = false, copied, reset;
    const navigator = {};
    const panel = component('partner-share-link', { navigator, setTimeout: callback => { reset = callback; } });
    panel.$refs = { url: { value: 'https://curso.example.test/escola/aula', select: () => { selected = true; } } };
    panel.$nextTick = callback => callback();
    await panel.copy();
    assert.ok(panel.manual && selected && !panel.copied);
    navigator.clipboard = { writeText: async value => { copied = value; } };
    await panel.copy();
    assert.equal(copied, panel.$refs.url.value);
    assert.ok(!panel.manual && panel.copied);
    reset();
    assert.equal(panel.copied, false);
});
