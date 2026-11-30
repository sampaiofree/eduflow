import assert from 'node:assert/strict';
import { test } from 'node:test';
import { courseImage } from '../../resources/js/course-image.js';

test('a completed image is ready immediately', () => {
    const component = courseImage();
    component.$refs = { image: { complete: true, naturalWidth: 480 } };
    component.$nextTick = (callback) => callback();

    component.init();

    assert.equal(component.imageState, 'ready');
});

test('a failed WebP is replaced by the original and the placeholder survives a second failure', () => {
    const component = courseImage();
    let hasSource = true;
    component.$refs = {
        image: { currentSrc: '/cover?largura=480', src: '/cover' },
        webp: {
            hasAttribute: () => hasSource,
            removeAttribute: () => { hasSource = false; },
        },
    };

    component.imageFailed();
    assert.equal(hasSource, false);
    assert.equal(component.imageState, 'loading');

    component.imageFailed();
    assert.equal(component.imageState, 'failed');
});
