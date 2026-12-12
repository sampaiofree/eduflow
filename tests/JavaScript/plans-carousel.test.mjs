import test from 'node:test';
import assert from 'node:assert/strict';
import { plansCarousel } from '../../resources/js/plans-carousel.js';

function carousel({ count = 3, width = 350, cardWidth = 300, gap = 20 } = {}) {
    const track = {
        clientWidth: width, clientLeft: 0, scrollLeft: 0,
        scrollWidth: Math.max(width, count * (cardWidth + gap) - gap),
        getBoundingClientRect: () => ({ left: 0 }),
        scrollTo({ left }) { this.scrollLeft = Math.max(0, Math.min(this.scrollWidth - width, left)); },
    };
    track.children = Array.from({ length: count }, (_, index) => ({
        getBoundingClientRect: () => ({ left: index * (cardWidth + gap) - track.scrollLeft }),
    }));
    const component = plansCarousel();
    component.$refs = { track };
    component.sync();
    globalThis.window = { matchMedia: () => ({ matches: true }) };
    return { component, track };
}

test('arrows stop at both ends and synchronize the position after native scrolling', () => {
    const { component, track } = carousel();
    assert.equal(component.overflow, true);
    assert.equal(component.atStart, true);
    component.step(-1);
    assert.equal(track.scrollLeft, 0);
    component.step(1);
    component.sync();
    assert.equal(component.position, 1);
    assert.equal(component.atStart, false);
    track.scrollLeft = track.scrollWidth - track.clientWidth;
    component.sync();
    assert.equal(component.atEnd, true);
    assert.equal(component.position, 2);
    component.step(1);
    assert.equal(track.scrollLeft, 590);
    component.step(-1);
    component.sync();
    assert.equal(track.scrollLeft, 320);
    assert.equal(component.atEnd, false);
});

test('desktop arrows move in both directions even when multiple cards are visible', () => {
    const { component, track } = carousel({ count: 5, width: 940 });
    component.step(1);
    component.sync();
    assert.equal(track.scrollLeft, 320);
    component.step(1);
    component.sync();
    assert.equal(track.scrollLeft, 640);
    assert.equal(component.atEnd, true);
    component.step(-1);
    component.sync();
    assert.equal(track.scrollLeft, 320);
    component.step(-1);
    component.sync();
    assert.equal(component.atStart, true);
});

for (const count of [0, 1, 2, 3]) {
    test(`controls stay hidden when ${count} cards fit`, () => {
        const { component } = carousel({ count, width: 1000 });
        assert.equal(component.overflow, false);
        assert.equal(component.atStart, true);
        assert.equal(component.atEnd, true);
    });
}

test('resizing reveals or hides controls based on actual overflow', () => {
    const { component, track } = carousel();
    track.clientWidth = track.scrollWidth;
    component.sync();
    assert.equal(component.overflow, false);
    track.clientWidth = 320;
    component.sync();
    assert.equal(component.overflow, true);
});
