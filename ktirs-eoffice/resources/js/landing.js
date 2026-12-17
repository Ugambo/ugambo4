import { setupInstallApp } from './install-app';

setupInstallApp();

/*
 * The public landing page: the menu on small screens, the back-to-top button and the tax assistance.
 * The assistance answers from a fixed list here in the browser: nothing typed is sent or saved.
 * Portal addresses come from Admin → Online services, by key (data-portals on the assistant).
 */

const header = document.querySelector('[data-landing-header]');
const nav = document.querySelector('[data-landing-nav]');
const toggle = document.querySelector('[data-landing-toggle]');
const toTop = document.querySelector('[data-to-top]');

function setMenu(open) {
    if (!nav || !toggle) return;
    nav.classList.toggle('hidden', !open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    toggle.setAttribute('aria-label', open ? 'Close navigation menu' : 'Open navigation menu');
}

if (toggle) {
    toggle.addEventListener('click', () => setMenu(nav.classList.contains('hidden')));
}
if (nav) {
    nav.querySelectorAll('a[href^="#"]').forEach((a) => a.addEventListener('click', () => {
        if (window.matchMedia('(max-width: 1023px)').matches) setMenu(false);
    }));
}

window.addEventListener('scroll', () => {
    const y = window.scrollY;
    if (header) header.classList.toggle('shadow-md', y > 40);
    if (toTop) {
        const show = y > 500;
        toTop.classList.toggle('invisible', !show);
        toTop.classList.toggle('opacity-0', !show);
    }
}, { passive: true });

if (toTop) {
    toTop.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));
}

/* ---------------------------------------------------------------- Read more */

// Long profiles and messages are cut to a few lines (resources/views/components/read-more.blade.php);
// the button shows only when the text is longer than that, and opens or closes it in full.
document.querySelectorAll('[data-more]').forEach((button) => {
    const text = document.getElementById(button.dataset.more);
    if (!text) return;
    const clamp = text.dataset.clamp;
    const check = () => {
        if (text.classList.contains(clamp)) button.classList.toggle('hidden', text.scrollHeight <= text.clientHeight + 2);
    };
    check();
    window.addEventListener('resize', check);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(check);
    button.addEventListener('click', () => {
        const open = !text.classList.toggle(clamp);
        button.setAttribute('aria-expanded', String(open));
        button.textContent = open ? button.dataset.lessLabel : button.dataset.moreLabel;
        if (!open) text.closest('article')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    });
});

/* ---------------------------------------------------------------- Tax assistance */

const box = document.querySelector('[data-tax-assistant]');
if (box) {
    let portals = {};
    try {
        portals = JSON.parse(box.dataset.portals || '{}') || {};
    } catch (e) {
        portals = {};
    }
    const org = box.dataset.org || 'KTIRS';
    const messages = box.querySelector('[data-ta-messages]');
    const form = box.querySelector('[data-ta-form]');
    const input = box.querySelector('[data-ta-input]');
    const clear = box.querySelector('[data-ta-clear]');
    const suggested = box.querySelector('[data-ta-suggested]');

    // A reply is a list of parts: text, or {portal: key}, which becomes a link when that portal is listed.
    const p = (key) => ({ portal: key });
    const has = (key) => Boolean(portals[key] && portals[key].url);
    const NOT_LISTED = `the official ${org} portal (see Online Services on this page)`;

    const RULES = [
        {
            topic: 'tin',
            test: /\b(tin|tax\s*id|taxpayer\s*id|identification)\b/i,
            reply: () => ['To apply for or manage a Tax Identification Number, start at ', p('revenue'), '. Follow its TIN registration steps and use the portal\u2019s checklist for the current requirements.'],
            followUp: () => ['Continue through the TIN service on ', p('revenue'), ' and follow the on-screen checklist. If you already have a TIN and need to check a record, use ', p('verify'), '.'],
        },
        {
            topic: 'annual-return',
            test: /\b(annual\s*return|file\s*(my\s*)?return|efile|e-?filing|paye|submit\s*(my\s*)?return)\b/i,
            reply: () => ['For annual returns and PAYE filing, use ', p('efiling'), '. Sign in or register, complete the return, review it, and submit it through the portal.'],
            followUp: () => ['Continue in ', p('efiling'), ' and follow its checklist before submitting. Keep your submission reference for follow-up. Deadlines and case status cannot be confirmed here.'],
        },
        {
            topic: 'clearance',
            test: /\b(clearance|tcc)\b/i,
            reply: () => ['Tax Clearance Certificate services are on ', p('revenue'), '. Open its Tax Clearance section and follow the current checklist. For a decision on your own case, contact ', org, ' through the portal.'],
            followUp: () => ['Use the Tax Clearance instructions on ', p('revenue'), ' and check the status there. Requirements depend on your case, so rely on the official checklist rather than sharing tax records here.'],
        },
        {
            topic: 'payment',
            test: /\b(pay|paying|payment|remit|remittance|settle|receipt)\b/i,
            reply: () => ['Use ', p('revenue'), ' to see the tax payment services and instructions. Follow the payment details shown there and keep the confirmation or receipt.'],
            followUp: () => ['After paying, keep the receipt and its reference number. For payment status or a discrepancy, use ', p('revenue'), '. Do not share payment references or personal details in this chat.'],
        },
        {
            topic: 'verification',
            test: /\b(verify|verification|check\s*(a\s*)?document|validate)\b/i,
            reply: () => ['Use ', p('verify'), ' to check a tax record or document. Enter the details asked for on that official site, not in this chat.'],
            followUp: () => ['Open ', p('verify'), ' and follow its verification form. If verification fails, use the contact or support details shown on that portal.'],
        },
        {
            topic: 'vehicle',
            test: /\b(vehicle|car|licen[cs]e|driver|number\s*plate|plate\s*number|road)\b/i,
            reply: () => ['For vehicle and road traffic services, use ', p('vcentral'), ' or its self service portal, ', p('vself'), '.'],
            followUp: () => ['Choose the vehicle service you need on ', p('vcentral'), ' and follow its instructions. Vehicle records and payments cannot be looked up here.'],
        },
        {
            topic: 'itas',
            test: /\b(itas|integrated\s*tax)\b/i,
            reply: () => (has('itas_old')
                ? ['ITAS is at ', p('itas'), ' and at ', p('itas_old'), '. Use the address given for your service.']
                : ['ITAS is at ', p('itas'), '.']),
            followUp: () => ['Open ', p('itas'), ' and use its help or contact details if you cannot sign in.'],
        },
        {
            topic: 'cmr',
            test: /\b(cmr|collection\s*management)\b/i,
            reply: () => ['The CMR portal is at ', p('cmr'), '.'],
            followUp: () => ['Open ', p('cmr'), ' and follow the instructions for your service. For an account or record issue, use the support route shown there.'],
        },
        {
            topic: 'registration',
            test: /\b(register|registration|create\s*(an\s*)?account|sign\s*up|signup|enrol+)\b/i,
            reply: () => ['Register on the portal for the service you need. Start with ', p('revenue'), ', or ', p('efiling'), ' for annual returns.'],
            followUp: () => ['Choose the portal for your service and use its Register or Create Account option: ', p('revenue'), ', or ', p('efiling'), ' for annual returns.'],
        },
        {
            topic: 'online-services',
            test: /\b(online\s*services?|available\s*services?|what\s*services|portals?)\b/i,
            reply: () => {
                const keys = Object.keys(portals);
                if (keys.length === 0) return [`The ${org} online services are listed under Online Services on this page.`];
                const parts = [`${org} online services include:`];
                keys.forEach((k) => parts.push('\n\u2022 ', p(k)));
                parts.push('\n\nTell me which service you need and I will point you to it.');
                return parts;
            },
            followUp: () => ['Which service do you need: TIN, annual return, payment, tax clearance, verification, ITAS, CMR or vehicle services?'],
        },
        {
            test: /\b(rates?|tax\s*bands?|due\s*dates?|deadlines?|penalt(y|ies)|assessment\s*amount)\b/i,
            reply: () => ['There is no verified answer here for current tax rates, deadlines, penalties or assessments. Please check ', p('revenue'), '. For a decision on your own case, contact ', org, ' through that portal.'],
        },
        {
            test: /\b(contact|speak\s*to\s*(a\s*)?(person|human|officer)|human|support\s*officer|phone|email|address|office)\b/i,
            reply: () => ['For help from an officer, see Contact and support at the foot of this page, or use the support details on ', p('revenue'), '.'],
        },
        {
            test: /\b(hi|hello|hey|salam|sannu|good\s*(morning|afternoon|evening))\b/i,
            reply: () => [`Hello! I can point you to ${org} services for TINs, returns, payments, tax clearance and verification. What do you need help with?`],
        },
        {
            test: /\b(thank|thanks|appreciate|na gode)\b/i,
            reply: () => [`You\u2019re welcome. Ask about another ${org} service whenever you need.`],
        },
    ];

    const FOLLOW = /\b(what next|next step|how do i continue|what documents|then what|tell me more|explain more|can you explain|how does that work)\b/i;
    const GREETING = `Hello! I can point you to ${org} services for TINs, returns, payments, tax clearance and document verification. What would you like help with?`;
    const UNKNOWN = 'I don\u2019t have a verified answer for that. I can point you to TIN services, annual returns, payments, tax clearance, document verification, ITAS, CMR and vehicle services. Which one do you mean?';

    let lastTopic = null;

    function answer(text) {
        const q = String(text || '').trim();
        if (q === '') return [`Please type a question about a ${org} service.`];
        for (const rule of RULES) {
            if (rule.test.test(q)) {
                if (rule.topic) lastTopic = rule;
                return rule.reply();
            }
        }
        if (lastTopic && FOLLOW.test(q)) return (lastTopic.followUp || lastTopic.reply)();
        return [UNKNOWN];
    }

    // Builds the reply with DOM nodes only (no HTML strings), so nothing typed can become markup.
    function appendText(el, text) {
        text.split('\n').forEach((line, i) => {
            if (i > 0) el.appendChild(document.createElement('br'));
            if (line) el.appendChild(document.createTextNode(line));
        });
    }

    function render(el, parts) {
        parts.forEach((part) => {
            if (typeof part === 'string') {
                appendText(el, part);
            } else if (part && part.portal) {
                const portal = portals[part.portal];
                if (portal && /^https?:\/\//i.test(portal.url)) {
                    const a = document.createElement('a');
                    a.href = portal.url;
                    a.target = '_blank';
                    a.rel = 'noopener noreferrer';
                    a.className = 'font-semibold text-brand-700 underline hover:text-brand-900';
                    a.textContent = portal.name;
                    el.appendChild(a);
                } else {
                    appendText(el, NOT_LISTED);
                }
            }
        });
    }

    function add(role, parts) {
        const row = document.createElement('div');
        row.className = role === 'user' ? 'flex justify-end' : 'flex justify-start';
        const bubble = document.createElement('div');
        bubble.className = role === 'user'
            ? 'max-w-[85%] rounded-2xl rounded-br-sm bg-brand-700 px-4 py-2.5 text-sm text-white'
            : 'max-w-[85%] rounded-2xl rounded-bl-sm bg-white px-4 py-2.5 text-sm leading-relaxed text-gray-800 shadow-sm ring-1 ring-gray-200';
        render(bubble, parts);
        row.appendChild(bubble);
        messages.appendChild(row);
        messages.scrollTop = messages.scrollHeight;
    }

    function ask(text) {
        const q = String(text || '').trim().slice(0, 300);
        if (q === '') return;
        add('user', [q]);
        const reply = answer(q);
        window.setTimeout(() => add('assistant', reply), 250);
    }

    function reset() {
        messages.replaceChildren();
        lastTopic = null;
        add('assistant', [GREETING]);
    }

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        ask(input.value);
        input.value = '';
        input.focus();
    });
    if (suggested) {
        suggested.querySelectorAll('[data-q]').forEach((btn) => btn.addEventListener('click', () => ask(btn.dataset.q)));
    }
    if (clear) clear.addEventListener('click', reset);

    // The chat window opens from the round button in the bottom-right corner (and from "Tax Assistance" links)
    const panel = box.querySelector('[data-ta-panel]');
    const toggle = box.querySelector('[data-ta-toggle]');
    const closeBtn = box.querySelector('[data-ta-close]');
    const hint = box.querySelector('[data-ta-hint]');
    const iconOpen = box.querySelector('[data-ta-icon-open]');
    const iconClose = box.querySelector('[data-ta-icon-close]');
    const isOpen = () => panel && !panel.classList.contains('hidden');

    function setOpen(open) {
        if (!panel || !toggle) return;
        panel.classList.toggle('hidden', !open);
        panel.classList.toggle('flex', open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Close tax assistance' : 'Open tax assistance');
        if (iconOpen) iconOpen.classList.toggle('hidden', open);
        if (iconClose) iconClose.classList.toggle('hidden', !open);
        if (hint) hint.classList.add('sm:hidden');
        if (open) {
            messages.scrollTop = messages.scrollHeight;
            if (window.matchMedia('(min-width: 640px)').matches) input.focus();
        } else {
            toggle.focus();
        }
    }

    if (toggle) toggle.addEventListener('click', () => setOpen(!isOpen()));
    if (closeBtn) closeBtn.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && isOpen()) setOpen(false);
    });
    document.querySelectorAll('a[href="#assistance"]').forEach((a) => a.addEventListener('click', (e) => {
        e.preventDefault();
        setOpen(true);
    }));
    if (hint) window.setTimeout(() => hint.classList.add('sm:hidden'), 12000);

    reset();
}
