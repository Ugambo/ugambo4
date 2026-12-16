/**
 * Alpine components and page behaviour for the strict Content Security Policy.
 *
 * The CSP build of Alpine only evaluates simple expressions in the markup
 * (no arrow functions, template literals, globals such as Math or window,
 * or several statements). Anything more lives here, in the bundled script,
 * and the views call it by name: x-data="travelForm({...})".
 *
 * Inline event attributes (onclick, onsubmit…) are blocked by the policy too,
 * so the views use data attributes that the listeners at the bottom handle:
 *   data-confirm="Question?"   on a form (asked on submit) or a button/link (asked on click)
 *   data-prompt="Question?" data-prompt-field="reason"   asks for text on submit and puts it in that field
 *   data-autosubmit            on a select or input: sends its form when it changes
 *   data-navigate              on a select: goes to the chosen option's value (a URL)
 *   data-print                 on a button: prints the page
 */

const money = (n) => '₦' + (Number(n) || 0).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const num = (v) => parseFloat(v) || 0;

export function registerMagics(Alpine) {
    Alpine.magic('str', () => (v) => (v === null || v === undefined ? '' : String(v)));
    Alpine.magic('naira', () => (n) => money(n));
    Alpine.magic('num', () => (n, dp = 2) => (Number(n) || 0).toLocaleString('en-NG', { minimumFractionDigits: dp, maximumFractionDigits: dp }));
}

export function registerComponents(Alpine) {
    // Two-step sign-in: switch to the recovery code box.
    Alpine.data('twoFactorChallenge', (recovery = false) => ({
        recovery,
        useRecovery() {
            this.recovery = true;
            this.$nextTick(() => this.$refs.rc && this.$refs.rc.focus());
        },
    }));

    // Tick-all box for a list of checkboxes with the given name.
    Alpine.data('tickAll', (name) => ({
        all: false,
        toggle() {
            this.$root.querySelectorAll('input[name="' + name + '"]').forEach((c) => { c.checked = this.all; });
        },
    }));

    // When one select changes, set another (x-ref="target") from a map: vehicle → its driver, kind of matter → our side.
    Alpine.data('fillFrom', (map) => ({
        map,
        fill(event) {
            const v = this.map[event.target.value];
            if (v !== undefined && v !== null && this.$refs.target) this.$refs.target.value = v;
        },
    }));

    // Broadcast a notice: show the list for the chosen audience (directorate, department or rank).
    Alpine.data('audienceChooser', (initial) => ({
        audience: initial || 'all',
        is(value) { return this.audience === value; },
    }));

    // Directorate → unit selects (admin user form, staff record form, posting form).
    Alpine.data('unitChooser', (dir, dept, map) => ({
        dir: dir === null || dir === undefined ? '' : String(dir),
        dept: dept === null || dept === undefined ? '' : String(dept),
        map,
        get units() { return this.map[this.dir] || []; },
        changedDirectorate() { this.dept = ''; },
    }));

    // Staff record page: tabs follow the address (#leave) so a tab can be linked to.
    Alpine.data('staffTabs', (openTab, modal) => ({
        tab: openTab || (window.location.hash || '#overview').slice(1),
        modal,
        init() {
            window.addEventListener('hashchange', () => { this.tab = (window.location.hash || '#overview').slice(1); });
        },
    }));

    // Picks a fee from the schedule for a hint under the amount box.
    //   table: { key: number } or { key: { amount, expires_on } }
    Alpine.data('feeHint', (kind, table) => ({
        kind,
        table,
        hint() {
            const f = this.table[this.kind];
            if (f === null || f === undefined) return 'Not in the fee schedule: enter it';
            if (typeof f !== 'object') return 'Blank = ' + money(f) + ' (fee schedule)';
            if (f.amount === null || f.amount === undefined) return 'Not in the fee schedule: enter it';
            return 'Blank = ' + money(f.amount) + (f.expires_on ? ', to ' + f.expires_on : '');
        },
    }));

    // Road taxes: register a vehicle.
    Alpine.data('vehicleForm', (cfg) => ({
        type: cfg.type,
        office: cfg.office,
        plateId: cfg.plateId,
        withLicence: cfg.withLicence,
        plates: cfg.plates,
        categories: cfg.categories,
        fees: cfg.fees,
        get choices() {
            return this.plates.filter((p) => p.category === this.categories[this.type] && (String(p.office) === this.office || p.office === null));
        },
        plateLabel(p) { return p.number + (p.office === null ? ' (headquarters)' : ''); },
        fee(kind) {
            const f = (this.fees[this.type] || {})[kind];
            return f && f.amount !== null ? money(f.amount) : 'not in the fee schedule: enter it';
        },
    }));

    // Stores: receipt, issue, transfer or adjustment voucher lines.
    Alpine.data('stockVoucher', (cfg) => ({
        storeId: cfg.storeId,
        stock: cfg.stock,
        items: cfg.items,
        lines: cfg.lines,
        info(id) { const s = this.stock[this.storeId] || {}; return s[id] || { q: 0, c: 0 }; },
        unit(id) { const i = this.items.find((x) => String(x.id) === String(id)); return i ? i.unit : ''; },
        add() { this.lines.push({ stock_item_id: '', quantity: '', unit_cost: '', note: '' }); },
        remove(i) { this.lines.splice(i, 1); if (!this.lines.length) this.add(); },
        inStore(id) {
            const s = this.info(id);
            return 'In this store: ' + s.q.toLocaleString() + ' ' + this.unit(id) + (s.c ? ' · average cost ₦' + s.c.toLocaleString() : '');
        },
    }));

    // Stores: issue against a requisition.
    Alpine.data('stockAvailable', (stock) => ({
        stock,
        avail(id) { const q = this.stock[id]; return q === undefined || q === null ? 0 : q; },
    }));

    // Procurement request lines.
    Alpine.data('procurementLines', (lines) => ({
        lines,
        lineTotal(l) { return num(l.quantity) * num(l.estimated_unit_cost); },
        total() { return this.lines.reduce((t, l) => t + this.lineTotal(l), 0); },
        add() { this.lines.push({ description: '', unit: '', quantity: '', estimated_unit_cost: '' }); },
        remove(i) { this.lines.splice(i, 1); if (!this.lines.length) this.add(); },
    }));

    // Revenue: monthly return amounts.
    Alpine.data('revenueReturn', (lines) => ({
        lines,
        total(k) { return Object.values(this.lines).reduce((s, l) => s + num(l[k]), 0); },
        unbanked() { return this.total('c') - this.total('b'); },
        hasUnbanked() { return Math.abs(this.unbanked()) > 0.004; },
    }));

    // Revenue: spread an annual target over twelve months.
    Alpine.data('targetSpread', () => ({
        annual: {},
        spread(h) {
            const a = num(this.annual[h]);
            const each = Math.floor((a / 12) * 100) / 100;
            for (let m = 1; m <= 12; m++) {
                const input = this.$root.querySelector('#t' + h + '_' + m);
                if (input) input.value = m === 12 ? (a - each * 11).toFixed(2) : each.toFixed(2);
            }
        },
    }));

    // Revenue: running total of ticked receipts when matching a bank line.
    Alpine.data('receiptTally', () => ({
        total: 0,
        tick(event, amount) {
            this.total = Math.round((this.total + (event.target.checked ? 1 : -1) * amount) * 100) / 100;
        },
    }));

    // Finance: net amount after deductions.
    Alpine.data('paymentNet', (cfg) => ({
        gross: cfg.gross, wht: cfg.wht, vat: cfg.vat, sd: cfg.sd, other: cfg.other,
        net() { return money(num(this.gross) - num(this.wht) - num(this.vat) - num(this.sd) - num(this.other)); },
    }));

    // Registry: a new incoming letter.
    Alpine.data('incomingLetter', (conf) => ({
        cameraPages: 0,
        chosen: [],
        conf,
        watchConf(event) { if (event.target.name === 'is_confidential') this.conf = event.target.checked; },
        filesChosen(event) { this.chosen = Array.from(event.target.files).map((f) => f.name); },
    }));

    // Travel: the allowance estimate while the request is typed.
    Alpine.data('travelForm', (cfg) => ({
        ...cfg,
        get grade() { return this.grades[this.traveller]; },
        get gl() { return String(this.grade).padStart(2, '0'); },
        get rate() {
            const b = this.bands.find((x) => x.from <= this.grade && x.to >= this.grade);
            return b ? b[this.scope] : 0;
        },
        get nights() {
            if (!this.from || !this.to) return 0;
            const n = Math.round((new Date(this.to) - new Date(this.from)) / 86400000);
            return n > 0 ? n : 0;
        },
        get bandShare() {
            const k = parseInt(this.km, 10);
            if (!k) return 0;
            const d = this.days.find((x) => x.from <= k && (x.to === null || x.to >= k));
            return d ? d.share : 0;
        },
        get dayShare() {
            if (this.scope === 'abroad' || !this.km) return 0;
            return (this.bandShare * (this.reason ? this.reasonShares[this.reason] : 100)) / 100;
        },
        get pct() { return +this.dayShare.toFixed(2); },
        get allowance() { return this.nights > 0 ? this.rate * this.nights : Math.round(this.rate * this.dayShare) / 100; },
        get estimate() { return this.allowance + num(this.fare) + num(this.other); },
        naira(n) { return money(n); },
    }));

    // A file chooser that searches the files the user may put a document into.
    // A surrounding form can make it confidential-only by binding data-confidential on the root.
    Alpine.data('filePicker', (chosen, url) => ({
        q: '',
        open: false,
        results: [],
        chosen,
        loading: false,
        timer: null,
        search() {
            clearTimeout(this.timer);
            this.timer = setTimeout(async () => {
                this.loading = true;
                const confidential = this.$root.dataset.confidential === '1';
                const res = await fetch(url + '?q=' + encodeURIComponent(this.q) + (confidential ? '&confidential=1' : ''), { headers: { Accept: 'application/json' } });
                this.results = res.ok ? await res.json() : [];
                this.loading = false;
                this.open = true;
            }, 200);
        },
        choose(f) { this.chosen = f; this.open = false; this.q = ''; },
        change() {
            this.chosen = null;
            this.$nextTick(() => this.$refs.q && this.$refs.q.focus());
        },
        get number() { return this.chosen ? this.chosen.number : ''; },
        get title() { return this.chosen ? this.chosen.title : ''; },
    }));

    // Leave application: days left of the chosen kind of leave.
    Alpine.data('leaveBalance', (lt, balances) => ({
        lt,
        balances,
        hint() {
            if (!this.lt || !(this.lt in this.balances)) return '';
            const b = this.balances[this.lt];
            return b === null ? 'No fixed yearly limit' : b + ' day(s) left this year';
        },
    }));

    // Compose a document.
    Alpine.data('documentForm', (cfg) => ({
        type: cfg.type,
        conf: cfg.conf,
        requireFile: cfg.requireFile,
        items: cfg.items,
        names: cfg.names,
        catalogue: cfg.catalogue,
        storeId: cfg.storeId,
        route: [],
        init() { this.refreshRoute(); },
        get personal() { return ['leave', 'hr_request'].includes(this.type); },
        get fileNeeded() { return this.requireFile && !this.conf && !this.personal; },
        get hasItems() { return ['voucher', 'store_requisition'].includes(this.type); },
        get hasAmounts() { return this.type === 'voucher'; },
        lineAmount(i) {
            const q = parseFloat(i.quantity || 1);
            const p = parseFloat(i.unit_price);
            return isNaN(p) ? null : q * p;
        },
        get total() { return this.items.reduce((s, i) => s + (this.lineAmount(i) || 0), 0); },
        money(n) { return n === null ? '' : money(n); },
        addItem() { this.items.push({ item_code: '', description: '', unit: '', quantity: null, unit_price: null }); },
        removeItem(i) { this.items.splice(i, 1); if (!this.items.length) this.addItem(); },
        stockItem(i) { return this.catalogue[(i.item_code || '').trim().toUpperCase()] || null; },
        fillFromCatalogue(i) {
            const c = this.stockItem(i);
            if (c) { i.item_code = c.code; i.description = c.name; i.unit = c.unit; }
        },
        inStock(i) {
            const c = this.stockItem(i);
            if (!c || !this.storeId) return '';
            const q = c.stock[this.storeId] || 0;
            return q > 0 ? 'In stock: ' + q.toLocaleString() + ' ' + c.unit : 'Out of stock at this store';
        },
        watchConf(event) { if (event.target.name === 'is_confidential') this.conf = event.target.checked; },
        sendThrough(id) {
            this.$dispatch('picker-set', { name: 'through_ids', id });
            this.refreshRoute();
        },
        refreshRoute() {
            this.$nextTick(() => {
                const through = [...this.$root.querySelectorAll('input[name="through_ids[]"]')].map((i) => this.names[i.value]);
                const to = this.$root.querySelector('input[name=addressed_to_id]');
                this.route = [...through, to ? this.names[to.value] : null].filter(Boolean);
            });
        },
    }));
}

/** Searchable person picker. options: [{id, name, detail}]; selected: array of ids (multiple) or a single id. */
export function registerPicker(Alpine) {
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
        typed() { this.open = true; this.active = 0; },
        down() { this.open = true; this.move(1); },
        backspace() {
            if (this.query === '' && this.selected.length) this.remove(this.selected[this.selected.length - 1]);
        },
        clear() {
            this.selected = [];
            this.$nextTick(() => this.$refs.input && this.$refs.input.focus());
        },
    }));
}

/** The data-* behaviours that replace inline event attributes. */
export function registerPageBehaviour() {
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        const submitter = event.submitter;
        const question = (submitter && submitter.dataset.confirm) || form.dataset.confirm;
        if (question && !window.confirm(question)) {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }
        if (form.dataset.prompt) {
            const answer = window.prompt(form.dataset.prompt);
            if (!answer) {
                event.preventDefault();
                event.stopImmediatePropagation();
                return;
            }
            const field = form.querySelector('[name="' + (form.dataset.promptField || 'reason') + '"]');
            if (field) field.value = answer;
        }
    }, true);

    document.addEventListener('click', (event) => {
        const el = event.target instanceof Element ? event.target.closest('[data-confirm], [data-print]') : null;
        if (!el) return;
        if (el.hasAttribute('data-print')) {
            event.preventDefault();
            window.print();
            return;
        }
        // Submit buttons are asked on submit (above), so Enter in a field is asked too.
        if (el instanceof HTMLFormElement || (el.form && el.type === 'submit')) return;
        if (!window.confirm(el.dataset.confirm)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    document.addEventListener('change', (event) => {
        const el = event.target;
        if (!(el instanceof Element)) return;
        if (el.hasAttribute('data-autosubmit') && el.form) {
            el.form.submit();
        } else if (el.hasAttribute('data-navigate') && el.value) {
            window.location.href = el.value;
        }
    });
}
