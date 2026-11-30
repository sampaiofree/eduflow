export function certificateGallery(imageCount) {
    return {
        activeImage: 0,

        step(direction) {
            this.activeImage = (this.activeImage + direction + imageCount) % imageCount;
        },

        openModel(dialog, enlargedImage, sourceImage) {
            enlargedImage.src = sourceImage.dataset?.full || sourceImage.src;
            enlargedImage.alt = sourceImage.alt;
            dialog.showModal();
        },
    };
}
