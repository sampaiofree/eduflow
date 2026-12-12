import assert from 'node:assert/strict';
import test from 'node:test';
import { certificateShowcase } from '../../resources/js/certificate-showcase.js';

test('initial selection follows administrative order without recording a click', () => {
    const state = certificateShowcase([12, 4, 8]);
    assert.equal(state.selected, 12);
    assert.equal(state.expanded, false);
});

test('selecting another certificate closes its curriculum and records only the explicit choice', () => {
    const state = certificateShowcase([12, 4, 8]);
    const events = [];
    state.track = (...args) => events.push(args);
    state.toggleContent(12);
    assert.equal(state.expanded, true);
    state.select(4);
    assert.equal(state.selected, 4);
    assert.equal(state.expanded, false);
    state.select(4);
    state.select(999);
    state.toggleContent(12);
    assert.deepEqual(events, [['certificate_content_view', 12], ['certificate_click', 4]]);
});

test('curriculum events occur on opening and never on closing or initial display', () => {
    const state = certificateShowcase([4]);
    const events = [];
    state.track = (...args) => events.push(args);
    state.toggleContent(4);
    state.toggleContent(4);
    assert.equal(state.expanded, false);
    assert.deepEqual(events, [['certificate_content_view', 4]]);
});

test('separate showcase instances keep independent selections', () => {
    const first = certificateShowcase([1, 2]);
    const second = certificateShowcase([1, 2]);
    first.track = () => {};
    first.select(2);
    first.toggleContent(2);
    assert.equal(first.selected, 2);
    assert.equal(first.expanded, true);
    assert.equal(second.selected, 1);
    assert.equal(second.expanded, false);
});

test('changing hours updates the fixed offer only for a valid new selection', () => {
    const state = certificateShowcase([12, 4]);
    const selections = [];
    state.track = () => {};
    state.$dispatch = (...args) => selections.push(args);
    state.select(4);
    state.select(4);
    state.select(999);
    assert.deepEqual(selections, [['course:certificate-selected', { id: 4 }]]);
});
