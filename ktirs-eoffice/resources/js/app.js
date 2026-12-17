// The CSP build: the page's Content-Security-Policy allows no eval, so markup
// expressions stay simple and the logic lives in ./components.js.
import Alpine from '@alpinejs/csp';
import { setupInstallApp } from './install-app';
import { registerComponents, registerMagics, registerPageBehaviour, registerPicker } from './components';

registerMagics(Alpine);
registerPicker(Alpine);
registerComponents(Alpine);
registerPageBehaviour();
setupInstallApp();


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
