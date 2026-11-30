export function courseImage() {
    return {
        imageState: 'loading',

        init() {
            this.$nextTick(() => {
                const image = this.$refs.image;
                if (image?.complete) {
                    if (image.naturalWidth) {
                        this.imageLoaded();
                    } else {
                        this.imageFailed();
                    }
                }
            });
        },

        imageLoaded() {
            this.imageState = 'ready';
        },

        imageFailed() {
            const { image, webp } = this.$refs;
            if (webp?.hasAttribute('srcset') && image.currentSrc && image.currentSrc !== image.src) {
                webp.removeAttribute('srcset');

                return;
            }

            this.imageState = 'failed';
        },
    };
}
