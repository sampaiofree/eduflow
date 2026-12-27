export function certificateGallery() {
    return {
        step(direction) {
            const track = this.$refs.slides;
            const slides = [...track.children].filter(slide => !slide.hidden);
            const distance = slides.length > 1
                ? slides[1].offsetLeft - slides[0].offsetLeft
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
