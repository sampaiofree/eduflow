import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

function component(page, globals) {
    const source = readFileSync(new URL('../../resources/views/filament/pages/' + page + '.blade.php', import.meta.url), 'utf8');
    const expression = source.match(/x-data="([^"]+)"/)[1];
    return vm.runInNewContext('(' + expression + ')', globals);
}

test('testing checkout accepts HTTPS links with a query and avoids unrelated destinations', () => {
    const plan = component('partner-sales', { URL, $wire: { entangle: () => null } });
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

test('the course link can be selected when copying is unavailable and success resets after retry', async () => {
    let selected = false, copied, reset;
    const navigator = {};
    const panel = component('partner-dashboard', { navigator, setTimeout: callback => { reset = callback; } });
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
