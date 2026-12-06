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

/**
 * Signature drawing pad: draws with mouse, finger or stylus on a canvas and
 * hands a transparent PNG (data URL) to a hidden input when the form is sent.
 */
Alpine.data('signaturePad', () => ({
    drawing: false,
    empty: true,
    ctx: null,

    init() {
        const canvas = this.$refs.canvas;
        const ratio = Math.max(window.devicePixelRatio || 1, 1);
        const resize = () => {
            const rect = canvas.getBoundingClientRect();
            canvas.width = rect.width * ratio;
            canvas.height = rect.height * ratio;
            this.ctx = canvas.getContext('2d');
            this.ctx.scale(ratio, ratio);
            this.ctx.lineWidth = 2.2;
            this.ctx.lineCap = 'round';
            this.ctx.lineJoin = 'round';
            this.ctx.strokeStyle = '#0b1f4d';
            this.empty = true;
        };
        resize();
        canvas.addEventListener('pointerdown', (e) => this.start(e));
        canvas.addEventListener('pointermove', (e) => this.move(e));
        ['pointerup', 'pointerleave', 'pointercancel'].forEach((ev) => canvas.addEventListener(ev, () => { this.drawing = false; }));
    },

    point(e) {
        const rect = this.$refs.canvas.getBoundingClientRect();
        return { x: e.clientX - rect.left, y: e.clientY - rect.top };
    },

    start(e) {
        e.preventDefault();
        this.$refs.canvas.setPointerCapture?.(e.pointerId);
        this.drawing = true;
        const p = this.point(e);
        this.ctx.beginPath();
        this.ctx.moveTo(p.x, p.y);
        this.ctx.lineTo(p.x + 0.1, p.y + 0.1);
        this.ctx.stroke();
        this.empty = false;
    },

    move(e) {
        if (!this.drawing) return;
        e.preventDefault();
        const p = this.point(e);
        this.ctx.lineTo(p.x, p.y);
        this.ctx.stroke();
    },

    clear() {
        const c = this.$refs.canvas;
        this.ctx.clearRect(0, 0, c.width, c.height);
        this.empty = true;
    },

    submit(e) {
        if (this.empty) {
            e.preventDefault();
            alert('Please draw your signature first.');
            return;
        }
        this.$refs.data.value = this.$refs.canvas.toDataURL('image/png');
    },
}));

Alpine.start();
