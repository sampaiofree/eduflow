import assert from 'node:assert/strict';
import { test } from 'node:test';
import { initializeMetaPixel } from '../../resources/js/meta-pixel.js';

function pixelHarness(t, configuration = null) {
    const scripts = [];
    const listeners = new Map();

    globalThis.window = {};
    globalThis.document = {
        querySelector: () => configuration,
        createElement: tagName => ({ tagName }),
        head: { append: script => scripts.push(script) },
        addEventListener(type, callback) {
            listeners.set(type, [...(listeners.get(type) ?? []), callback]);
        },
    };
    t.after(() => {
        delete globalThis.window;
        delete globalThis.document;
    });

    return {
        scripts,
        queue: () => window.fbq?.queue,
        activate(planId, options = {}) {
            const link = planId ? { dataset: { metaPixelPlanId: planId } } : null;
            const event = {
                type: 'click',
                isTrusted: true,
                defaultPrevented: false,
                button: 0,
                target: { closest: () => link },
                preventDefault() { this.defaultPrevented = true; },
                ...options,
            };

            for (const listener of listeners.get(event.type) ?? []) {
                listener(event);
            }

            return event;
        },
    };
}

test('pages without a school Pixel configuration never load the SDK', t => {
    const harness = pixelHarness(t);

    initializeMetaPixel();

    assert.deepEqual(harness.scripts, []);
    assert.equal(harness.queue(), undefined);
});

test('a course tab sends one PageView and ViewContent to its school Pixel', t => {
    const harness = pixelHarness(t, { content: '123456789', dataset: { courseId: '42' } });

    initializeMetaPixel();
    initializeMetaPixel();

    assert.deepEqual(harness.scripts, [
        { tagName: 'script', async: true, src: 'https://connect.facebook.net/en_US/fbevents.js' },
    ]);
    assert.deepEqual(harness.queue(), [
        ['set', 'autoConfig', false, '123456789'],
        ['init', '123456789'],
        ['trackSingle', '123456789', 'PageView'],
        ['trackSingle', '123456789', 'ViewContent', { content_ids: ['42'] }],
    ]);
});

test('a media reader sends only PageView', t => {
    const harness = pixelHarness(t, { content: '123456789', dataset: {} });

    initializeMetaPixel();

    assert.deepEqual(harness.queue().slice(2), [['trackSingle', '123456789', 'PageView']]);
});

test('only actual checkout link activations send InitiateCheckout and the blocked SDK leaves navigation available', t => {
    const harness = pixelHarness(t, { content: '123456789', dataset: { courseId: '42' } });
    initializeMetaPixel();
    initializeMetaPixel();

    harness.activate(null);
    harness.activate('15', { isTrusted: false });
    harness.activate('15', { defaultPrevented: true });
    harness.activate('15', { type: 'auxclick', button: 2 });
    assert.equal(harness.queue().length, 4);

    const firstCheckout = harness.activate('15');
    const secondCheckout = harness.activate('15', { type: 'auxclick', button: 1 });

    assert.equal(firstCheckout.defaultPrevented, false);
    assert.equal(secondCheckout.defaultPrevented, false);
    assert.deepEqual(harness.queue().slice(4), [
        ['trackSingle', '123456789', 'InitiateCheckout', { content_ids: ['15'] }],
        ['trackSingle', '123456789', 'InitiateCheckout', { content_ids: ['15'] }],
    ]);
});
