import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

function verification() {
    const template = readFileSync(new URL('../../resources/views/filament/partner-registration.blade.php', import.meta.url), 'utf8');
    const window = new EventTarget();
    const document = new EventTarget();
    const confirm = { dataset: { pending: 'Verificando…' }, textContent: 'Confirmar' };
    const resend = { dataset: { pending: 'Reenviando…' }, textContent: 'Reenviar' };
    const help = { hidden: true };
    const code = Object.assign(new EventTarget(), { value: '', selectionStart: 0, selectionEnd: 0 });
    const submissions = [];
    document.getElementById = id => ({ code, 'paste-help': help, 'confirm-code': confirm })[id];
    document.querySelectorAll = () => [confirm, resend];
    code.form = {
        requestSubmit(submitter) {
            const event = Object.assign(new Event('submit', { cancelable: true }), { submitter });
            if (document.dispatchEvent(event)) submissions.push(code.value);
        },
    };
    vm.runInNewContext(template.match(/<script>([\s\S]*?)<\/script>/)[1], { window, document });

    return {
        code, confirm, resend, help, submissions, window,
        paste: text => code.dispatchEvent(Object.assign(new Event('paste', { cancelable: true }), { clipboardData: { getData: () => text } })),
    };
}

test('pasting six digits confirms once, keeps leading zeros and restores controls on back navigation', () => {
    const { code, confirm, resend, help, submissions, window, paste } = verification();
    assert.equal(help.hidden, false);
    paste('001234');
    assert.equal(confirm.textContent, 'Verificando…');
    assert.ok(confirm.disabled && resend.disabled);
    paste('123456');
    code.form.requestSubmit(confirm);
    assert.deepEqual(submissions, ['001234']);

    window.dispatchEvent(new Event('pageshow'));
    assert.equal(confirm.textContent, 'Confirmar');
    assert.ok(!confirm.disabled && !resend.disabled);
    code.selectionEnd = code.value.length;
    paste('123456');
    assert.deepEqual(submissions, ['001234', '123456']);
});

test('typing or pasting incomplete, oversized or mixed codes never consumes a verification attempt', () => {
    const { code, submissions, paste } = verification();
    for (const text of ['12345', '1234567', '12345x', '123 456', '123456\n']) paste(text);
    code.value = '123456';
    code.dispatchEvent(new Event('input'));
    code.selectionEnd = 3;
    paste('654321');
    assert.deepEqual(submissions, []);
});
