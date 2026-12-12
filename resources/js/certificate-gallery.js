export function certificateGallery() {
    return {
        step(direction) {
            const track = this.$refs.slides;
            const distance = track.children.length > 1
                ? track.children[1].offsetLeft - track.children[0].offsetLeft
                : track.clientWidth;
            track.scrollBy({ left: direction * distance });
        },

        openModel(dialog, enlargedImage, sourceImage) {
            enlargedImage.src = sourceImage.dataset?.full || sourceImage.src;
            enlargedImage.alt = sourceImage.alt;
            dialog.showModal();
        },
    };
}
