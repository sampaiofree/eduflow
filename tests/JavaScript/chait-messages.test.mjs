import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

function editor() {
    const source = readFileSync(new URL('../../resources/views/filament/resources/schools/pages/chait-messages.blade.php', import.meta.url), 'utf8');
    const expression = source.match(/x-data="([^"]+)"/)[1].replace('@js($messageEvents)', 'events');
    const events = {
        'student.enrollment_added': { saved: 'Olá, {nome}!', variables: { '{nome}': 'Ana {curso}', '{curso}': 'Inglês' } },
        'student.password_reset': { saved: 'Código {codigo}', variables: { '{codigo}': '001234' } },
    };
    const state = vm.runInNewContext('(' + expression + ')', { events });
    state.init();
    return state;
}

test('inserting a variable replaces the selection and the preview fills each value only once', () => {
    const state = editor();
    const field = {
        value: 'Olá, {nome}!\nCURSO 👋',
        selectionStart: 13,
        selectionEnd: 18,
        setRangeText(text, start, end, caret) {
            assert.equal(caret, 'end');
            this.value = this.value.slice(0, start) + text + this.value.slice(end);
        },
        focus() { this.focused = true; },
    };
    state.$refs = { message: field };

    state.insert('{curso}');

    assert.ok(field.focused);
    assert.equal(state.current.draft, 'Olá, {nome}!\n{curso} 👋');
    assert.equal(state.preview, 'Olá, Ana {curso}!\nInglês 👋');
});

test('drafts stay with their events and a rejected save keeps the previous message', async () => {
    const state = editor();
    state.current.draft = 'Olá, {nome}! {curso}';
    state.selected = 'student.password_reset';
    assert.equal(state.preview, 'Código 001234');
    state.current.draft = 'Texto sem código';
    state.$wire = { saveChaitMessage: async () => false };

    await state.save();

    assert.equal(state.errorEvent, 'student.password_reset');
    assert.equal(state.current.saved, 'Código {codigo}');
    assert.equal(state.current.draft, 'Texto sem código');
    state.selected = 'student.enrollment_added';
    assert.equal(state.current.draft, 'Olá, {nome}! {curso}');
});

test('saving while switching events preserves edits made during the request', async () => {
    const state = editor();
    state.$wire = {
        async saveChaitMessage(event, text) {
            assert.equal(event, 'student.enrollment_added');
            assert.equal(text, 'Olá, {nome}! {curso}');
            return true;
        },
    };
    state.current.draft = 'Olá, {nome}! {curso}';
    const saving = state.save();
    state.current.draft = 'Mais uma edição';
    state.selected = 'student.password_reset';
    await saving;

    assert.equal(state.current.saved, 'Código {codigo}');
    state.selected = 'student.enrollment_added';
    assert.equal(state.current.saved, 'Olá, {nome}! {curso}');
    assert.equal(state.current.draft, 'Mais uma edição');
});
