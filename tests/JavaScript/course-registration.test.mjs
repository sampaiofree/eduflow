import assert from 'node:assert/strict';
import test from 'node:test';
import { initializeWhatsAppMask, registrationDestination } from '../../resources/js/course-registration.js';

test('registration opens the selected lesson or booklet and otherwise starts with the first unlocked video', () => {
    const result = { start_url: '/aulas/1', unlocked: { video: 2, pdf: 1 } };
    assert.deepEqual(registrationDestination(result), { href: '/aulas/1', label: 'Assistir à aula' });
    assert.deepEqual(registrationDestination(result, { return: '/aulas/2', media: 'video' }), { href: '/aulas/2', label: 'Assistir à aula' });
    assert.deepEqual(registrationDestination(result, { return: '/apostilas/4', media: 'pdf' }), { href: '/apostilas/4', label: 'Abrir apostila' });
    assert.deepEqual(registrationDestination({ start_url: '/apostilas/4', unlocked: { pdf: 1, video: 0 } }),
        { href: '/apostilas/4', label: 'Abrir apostila' });
});

test('certificate registration preserves the selected certificate even without free materials', () => {
    const result = { start_url: null, unlocked: { video: 0, pdf: 0 } };
    assert.equal(registrationDestination(result), null);
    assert.deepEqual(registrationDestination(result, { certificatePlans: '/planos?certificado=3' }),
        { href: '/planos?certificado=3', label: 'Ver planos com este certificado' });
});

function phoneField() {
    const input = new EventTarget();
    let value = '';
    Object.defineProperty(input, 'value', {
        get: () => value,
        set: next => {
            value = next;
            input.selectionStart = next.length;
        },
    });
    input.setSelectionRange = (start) => { input.selectionStart = start; };
    initializeWhatsAppMask(input);

    return {
        input,
        edit(value, caret = value.length, inputType = 'insertText') {
            input.value = value;
            input.selectionStart = caret;
            input.dispatchEvent(Object.assign(new Event('input'), { inputType }));
            return input.value;
        },
    };
}

test('the WhatsApp mask formats typed and pasted Brazilian numbers with an area code', () => {
    const field = phoneField();
    for (const digit of '62995772922') field.edit(field.input.value + digit);
    assert.equal(field.input.value, '(62) 99577-2922');
    assert.equal(field.edit('6295772922'), '(62) 9577-2922');
    assert.equal(field.edit('6233332922'), '(62) 3333-2922');
    assert.equal(field.edit('+5562995772922'), '+55 (62) 99577-2922');
});

test('the WhatsApp mask preserves international numbers and leaves excess digits for validation', () => {
    const field = phoneField();
    assert.equal(field.edit('+1 202 555 0114'), '+1 202 555 0114');
    assert.equal(field.edit('(62) 999577-2922'), '(62) 999577-2922');
    assert.equal(field.edit(''), '');
});

test('the WhatsApp mask lets both delete keys pass a restored separator', () => {
    const field = phoneField();
    assert.equal(field.edit('(62) 995772922', 10, 'deleteContentBackward'), '(62) 99577-2922');
    assert.equal(field.input.selectionStart, 10);
    assert.equal(field.edit('(62) 995772922', 10, 'deleteContentForward'), '(62) 99577-2922');
    assert.equal(field.input.selectionStart, 11);
});
