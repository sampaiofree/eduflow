import assert from 'node:assert/strict';
import { test } from 'node:test';
import { courseImage } from '../../resources/js/course-image.js';
import { certificateGallery } from '../../resources/js/certificate-gallery.js';

test('certificate previews load only the configured side and plan and recover after a failed image', () => {
    const gallery = certificateGallery({ 3: { front: '/3/front', back: '/3/back' }, 5: { front: '/5/front' } });
    const image = { src: '/3/front', getAttribute(name) { return this[name]; } };
    gallery.$refs = { image };
    gallery.imageLoaded();
    gallery.display(3, 'front');
    assert.equal(gallery.imageState, 'ready');
    gallery.display(3, 'back');
    assert.equal(gallery.imageState, 'loading');
    assert.equal(image.src, '/3/back');
    gallery.imageFailed();
    gallery.display(5, 'back');
    gallery.display(42, 'front');
    assert.equal(image.src, '/3/back');
    assert.equal(gallery.imageState, 'failed');
    gallery.display(5, 'front');
    assert.equal(image.src, '/5/front');
    assert.equal(gallery.imageState, 'loading');
    gallery.imageLoaded();
    assert.equal(gallery.imageState, 'ready');
});

test('a completed image is ready immediately', () => {
    const component = courseImage();
    component.$refs = { image: { complete: true, naturalWidth: 480 } };
    component.$nextTick = (callback) => callback();

    component.init();

    assert.equal(component.imageState, 'ready');
});

test('a broken certificate preview keeps the placeholder even when it failed before initialization', () => {
    const component = courseImage();
    component.$refs = { image: { complete: true, naturalWidth: 0 } };
    component.$nextTick = (callback) => callback();

    component.init();

    assert.equal(component.imageState, 'failed');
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
