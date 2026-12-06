import Alpine from 'alpinejs';

/**
 * Searchable person picker.
 *   options:  [{id, name, detail}]
 *   selected: array of ids (multiple) or a single id
 */
Alpine.data('picker', (options, selected, multiple = false, name = '') => ({
    options,
    name,
    multiple,
    selected: multiple ? (selected || []).map(Number) : (selected ? [Number(selected)] : []),
    query: '',
    open: false,
    active: 0,

    get matches() {
        const q = this.query.trim().toLowerCase();
        const pool = this.options.filter((o) => !this.selected.includes(o.id));
        const found = q === '' ? pool : pool.filter((o) => (o.name + ' ' + o.detail).toLowerCase().includes(q));
        return found.slice(0, 50);
    },
    get chosen() {
        return this.selected.map((id) => this.options.find((o) => o.id === id)).filter(Boolean);
    },
    choose(option) {
        if (!option) return;
        this.selected = this.multiple ? [...this.selected, option.id] : [option.id];
        this.query = '';
        this.active = 0;
        if (!this.multiple) this.open = false;
        this.$dispatch('picked', { id: option.id });
    },
    // Another control can set this picker: $dispatch('picker-set', { name, id })
    setFromEvent(detail) {
        if (detail.name !== this.name) return;
        const option = this.options.find((o) => o.id === Number(detail.id));
        if (option && !this.selected.includes(option.id)) this.choose(option);
    },
    remove(id) {
        this.selected = this.selected.filter((s) => s !== id);
    },
    move(step) {
        const n = this.matches.length;
        if (n) this.active = (this.active + step + n) % n;
    },
}));

window.Alpine = Alpine;

Alpine.start();
