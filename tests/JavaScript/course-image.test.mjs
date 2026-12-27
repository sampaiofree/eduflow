import assert from 'node:assert/strict';
import { test } from 'node:test';
import { courseImage } from '../../resources/js/course-image.js';
import { certificateGallery } from '../../resources/js/certificate-gallery.js';

test('certificate navigation skips unavailable images when measuring the next slide', () => {
    const gallery = certificateGallery();
    let offset = 0;
    gallery.$refs = { slides: {
        children: [{ hidden: true, offsetLeft: 0 }, { offsetLeft: 12 }, { offsetLeft: 302 }],
        scrollBy: ({ left }) => { offset += left; },
    } };

    gallery.step(1);
    assert.equal(offset, 290);
    gallery.step(-1);
    assert.equal(offset, 0);
});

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
