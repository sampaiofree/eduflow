export function certificateGallery() {
    return {
        step(direction) {
            this.$refs.slides.scrollBy({ left: direction * this.$refs.slides.clientWidth });
        },

        openModel(dialog, enlargedImage, sourceImage) {
            enlargedImage.src = sourceImage.dataset?.full || sourceImage.src;
            enlargedImage.alt = sourceImage.alt;
            dialog.showModal();
        },
    };
}
