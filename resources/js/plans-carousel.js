export function plansCarousel() {
    return {
        overflow: false,
        atStart: true,
        atEnd: true,
        position: 0,
        count: 0,
        observer: null,

        init() {
            this.$nextTick(() => {
                this.observer = new ResizeObserver(() => this.sync());
                this.observer.observe(this.$refs.track);
                for (const card of this.$refs.track.children) this.observer.observe(card);
                this.sync();
            });
        },

        destroy() {
            this.observer?.disconnect();
        },

        sync() {
            const track = this.$refs.track;
            const cards = [...track.children];
            const maximum = Math.max(0, track.scrollWidth - track.clientWidth);
            this.count = cards.length;
            this.overflow = maximum > 2;
            this.atStart = track.scrollLeft <= 2;
            this.atEnd = track.scrollLeft >= maximum - 2;
            const left = track.getBoundingClientRect().left + track.clientLeft;
            const distances = cards.map(card => Math.abs(card.getBoundingClientRect().left - left));
            this.position = this.atEnd && this.overflow ? cards.length - 1 : Math.max(0, distances.indexOf(Math.min(...distances)));
        },

        step(direction) {
            const track = this.$refs.track;
            const cards = [...track.children];
            const maximum = Math.max(0, track.scrollWidth - track.clientWidth);
            const left = track.getBoundingClientRect().left + track.clientLeft;
            const targets = [...new Set(cards.map(card => Math.max(0, Math.min(maximum, track.scrollLeft + card.getBoundingClientRect().left - left))))];
            const target = direction > 0 ? targets.find(value => value > track.scrollLeft + 2) : [...targets].reverse().find(value => value < track.scrollLeft - 2);
            if (target === undefined) return;
            track.scrollTo({ left: target, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
        },
    };
}
