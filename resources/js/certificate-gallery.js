import { courseImage } from './course-image.js';

export function certificateGallery(previews) {
    return {
        ...courseImage(),
        previews,
        side: 'front',

        display(plan, side) {
            const source = this.previews[plan]?.[side];
            const image = this.$refs.image;
            if (!source || image.getAttribute('src') === source) return;

            this.imageState = 'loading';
            image.src = source;
        },
    };
}
