import assert from 'node:assert/strict';
import { test } from 'node:test';
import { registerMaterialReader } from '../../resources/js/material-reader-bootstrap.js';

for (const [format, name] of [['pdf', 'pdfReader'], ['images', 'imageReader']]) {
    test(`${format} registers only its own reader after the module resolves`, async () => {
        const registrations = [];
        const requested = [];
        const factory = () => ({ page: 1 });
        let complete;
        const loaders = Object.fromEntries(['pdf', 'images'].map(type => [type, () => {
            requested.push(type);
            return new Promise(resolve => { complete = resolve; });
        }]));

        const loading = registerMaterialReader({ data: (...args) => registrations.push(args) }, format, loaders);

        assert.deepEqual(requested, [format]);
        assert.deepEqual(registrations, []);
        complete(factory);
        await loading;
        assert.deepEqual(registrations, [[name, factory]]);
    });
}

test('pages without a supported reader do not request reader modules', async () => {
    const unexpected = () => { throw new Error('Unexpected reader initialization'); };

    for (const format of [undefined, '', 'video', 'constructor', '__proto__']) {
        await registerMaterialReader({ data: unexpected }, format, { pdf: unexpected, images: unexpected });
    }
});

test('a failed reader chunk exposes retry without preventing Alpine from starting', async t => {
    let factory;
    const originalWindow = globalThis.window;
    let reloads = 0;
    globalThis.window = { location: { reload() { reloads++; } } };
    t.after(() => {
        if (originalWindow === undefined) delete globalThis.window;
        else globalThis.window = originalWindow;
    });

    await registerMaterialReader({ data: (_, value) => { factory = value; } }, 'pdf', {
        pdf: () => Promise.reject(new Error('Network unavailable')),
    });
    const reader = factory();

    assert.equal(reader.error, true);
    assert.equal(reader.loading, false);
    assert.equal(reader.pageReady, false);
    assert.doesNotThrow(() => reader.go(2));
    const input = { value: 'broken' };
    reader.commitPage(input);
    assert.equal(input.value, 1);
    reader.retry();
    assert.equal(reloads, 1);
});
