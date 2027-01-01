import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

function editor() {
    const source = readFileSync(new URL('../../resources/views/filament/resources/courses/certificate-layout.blade.php', import.meta.url), 'utf8');
    const expression = source.slice(source.indexOf('x-data="{') + 8, source.indexOf('}">', source.indexOf('x-data="{')) + 1)
        .replace('$wire.$entangle(@js($getStatePath()))', '{}')
        .replace('@js($templates)', '{ front: { label: "Frente" }, back: { label: "Verso" } }')
        .replace('@js($fields)', '{ student_name: "Nome", qr_code: "QR", curriculum: "Grade" }')
        .replace('@js(array_key_first($templates))', '"front"')
        .replace('@js(\\App\\Services\\CertificateRenderer::EXAMPLE)', '{}')
        .replace("@js(['student_name', 'qr_code', 'hours'])", '["student_name", "qr_code", "hours"]')
        .replaceAll('&amp;', '&');
    const state = vm.runInNewContext(`(${expression})`);
    state.$refs = { stage: { getBoundingClientRect: () => ({ width: 500, height: 350 }) } };
    state.ratio = 10 / 7;
    return state;
}

const pointer = (x, y) => ({ clientX: x, clientY: y, pointerId: 1, currentTarget: { setPointerCapture() {} } });

test('dragging uses proportional coordinates and keeps the text inside the artwork', () => {
    const state = editor();
    state.position();
    state.begin(pointer(50, 50), 'student_name');
    state.move(pointer(100, 85));
    assert.equal(state.box.x, 0.2);
    assert.equal(state.box.y, 0.3);
    state.move(pointer(1500, 1500));
    assert.equal(state.box.x, 0.55);
    assert.ok(state.box.y < 1);
});

test('resizing a text box preserves its font and resizing a QR preserves its square bounds', () => {
    const state = editor();
    state.position();
    state.begin(pointer(0, 0), 'student_name', true);
    state.move(pointer(50, 0));
    assert.equal(state.box.width, 0.55);
    assert.equal(state.box.font_ratio, 0.025);
    state.selected = 'qr_code';
    state.position();
    state.begin(pointer(0, 0), 'qr_code', true);
    state.move(pointer(1000, 1000));
    assert.ok(state.box.x + state.box.size <= 1);
    assert.ok(state.box.y + state.box.size * state.ratio <= 1.0001);
    assert.equal(state.itemStyle(state.box, 'qr_code').aspectRatio, '1');
});

test('curriculum can only be placed on the back and its height resizes independently from its font', () => {
    const state = editor();
    state.selected = 'curriculum';
    state.position();
    assert.equal(state.box, undefined);
    state.side = 'back';
    state.position();
    state.begin(pointer(0, 0), 'curriculum', true);
    state.move(pointer(50, 35));
    assert.equal(state.box.width, 0.55);
    assert.equal(state.box.height, 0.6);
    assert.equal(state.box.font_ratio, 0.025);
});

test('overlap warnings follow the current side and QR cannot be added to the back', () => {
    const state = editor();
    state.position();
    state.selected = 'hours';
    state.position();
    assert.equal(state.overlaps, true);
    state.side = 'back';
    assert.equal(state.overlaps, false);
    state.selected = 'qr_code';
    state.position();
    assert.equal(state.box, undefined);
});

test('required fields recognize all saved title variants and protect the only title', () => {
    for (const title of ['course_title', 'course_certificate_title', 'certificate_title']) {
        const state = editor();
        assert.deepEqual([...state.missing], ['student_name', 'qr_code', 'hours', 'course_certificate_title']);
        for (const key of ['student_name', 'qr_code', 'hours', title]) {
            state.chooseField(key);
            state.position();
        }
        assert.equal(state.missing.length, 0);
        state.remove();
        assert.ok(state.layout[title]);
        state.chooseField(title === 'course_title' ? 'course_certificate_title' : 'course_title');
        state.position();
        assert.equal(state.removable, true);
        state.remove();
        assert.equal(state.box, undefined);
        assert.equal(state.missing.length, 0);
    }
});

test('selecting a saved field opens its side and a background click keeps its position', () => {
    const state = editor();
    state.chooseField('curriculum');
    assert.equal(state.side, 'back');
    state.position(0.15, 0.22);
    state.chooseSide('front');
    assert.equal(state.selected, 'qr_code');
    state.chooseField('curriculum');
    assert.equal(state.side, 'back');
    state.mark({ currentTarget: state.$refs.stage, clientX: 200, clientY: 100 });
    assert.equal(state.box.x, 0.15);
    assert.equal(state.box.y, 0.22);
});
