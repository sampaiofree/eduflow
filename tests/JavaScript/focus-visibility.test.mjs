import assert from 'node:assert/strict';
import { test } from 'node:test';
import { initializeFocusVisibility } from '../../resources/js/focus-visibility.js';

function focusHarness(t) {
    const document = new EventTarget();
    document.documentElement = { dataset: {} };
    const original = Object.getOwnPropertyDescriptor(globalThis, 'document');
    Object.defineProperty(globalThis, 'document', { value: document, configurable: true });
    t.after(() => {
        if (original) Object.defineProperty(globalThis, 'document', original);
        else delete globalThis.document;
    });
    initializeFocusVisibility();

    return document;
}

test('focus visibility initially follows the browser until the user interacts', t => {
    const document = focusHarness(t);

    assert.equal(document.documentElement.dataset.focusInput, undefined);
});

for (const pointerType of ['touch', 'mouse', 'pen']) {
    test(`${pointerType} activation sets pointer focus before a dialog opens`, t => {
        const document = focusHarness(t);
        let focusInputOnOpen;
        document.addEventListener('click', () => { focusInputOnOpen = document.documentElement.dataset.focusInput; });

        document.dispatchEvent(Object.assign(new Event('pointerdown'), { pointerType }));
        document.dispatchEvent(new Event('click'));

        assert.equal(focusInputOnOpen, 'pointer');
    });
}

test('keyboard navigation restores focus indicators and a later touch hides them again', t => {
    const document = focusHarness(t);
    document.dispatchEvent(new Event('pointerdown'));

    document.dispatchEvent(Object.assign(new Event('keydown'), { key: 'Tab', shiftKey: true }));

    assert.equal(document.documentElement.dataset.focusInput, 'keyboard');

    document.dispatchEvent(new Event('pointerdown'));

    assert.equal(document.documentElement.dataset.focusInput, 'pointer');
});

test('browser shortcuts do not switch pointer focus to keyboard focus', t => {
    const document = focusHarness(t);
    document.dispatchEvent(new Event('pointerdown'));

    for (const modifier of ['metaKey', 'ctrlKey', 'altKey']) {
        document.dispatchEvent(Object.assign(new Event('keydown'), { key: 'l', [modifier]: true }));
    }

    assert.equal(document.documentElement.dataset.focusInput, 'pointer');
});
