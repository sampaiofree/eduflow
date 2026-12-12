export function certificateShowcase(ids) {
    return {
        selected: ids[0],
        expanded: false,

        select(id) {
            if (!ids.includes(id) || id === this.selected) return;
            this.expanded = false;
            this.selected = id;
            this.$dispatch?.('course:certificate-selected', { id });
            this.track('certificate_click', id);
        },

        toggleContent(id) {
            if (id !== this.selected) return;
            this.expanded = !this.expanded;
            if (this.expanded) this.track('certificate_content_view', id);
        },

        track(type, id) {
            document.dispatchEvent(new CustomEvent('course:certificate-event', { detail: { type, id } }));
        },
    };
}
