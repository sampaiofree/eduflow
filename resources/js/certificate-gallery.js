export function certificateGallery(imageCount) {
    return {
        activeImage: 0,
        unavailableImages: [],

        step(direction) {
            this.activeImage = (this.activeImage + direction + imageCount) % imageCount;
        },

        markUnavailable(index) {
            this.unavailableImages[index] = true;
        },

        openModel(dialog, enlargedImage, sourceImage) {
            enlargedImage.src = sourceImage.src;
            enlargedImage.alt = sourceImage.alt;
            dialog.showModal();
        },
    };
}
