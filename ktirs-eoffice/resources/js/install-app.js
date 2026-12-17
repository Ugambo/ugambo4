/**
 * Installing the e-Office as an app. Registers the service worker (public/sw.js) and wires the
 * "Install app" buttons: they stay hidden until the browser says the e-Office can be installed
 * (Chrome and Edge on Android, Windows, macOS and ChromeOS), and are hidden again once it is.
 * On an iPhone or iPad, where Safari has no install button, [data-install-ios] notes explain
 * "Share → Add to Home Screen" instead. Both start with the class "hidden". Nothing shows inside the installed app itself.
 */
export function setupInstallApp() {
    const meta = document.querySelector('meta[name="eoffice-service-worker"]');
    if (meta && 'serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register(meta.content).catch(() => { /* the site works the same without it */ });
        });
    }

    const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    const buttons = () => document.querySelectorAll('[data-install-app]');
    const show = (on) => buttons().forEach((el) => el.classList.toggle('hidden', !on));
    let deferred = null;

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferred = event;
        show(true);
    });

    window.addEventListener('appinstalled', () => {
        deferred = null;
        show(false);
    });

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-install-app]');
        if (!button || !deferred) return;
        event.preventDefault();
        const prompt = deferred;
        deferred = null;
        show(false);
        prompt.prompt();
        try { await prompt.userChoice; } catch { /* closed */ }
    });

    const ua = window.navigator.userAgent;
    const ios = /iPhone|iPad|iPod/.test(ua) || (ua.includes('Macintosh') && navigator.maxTouchPoints > 1);
    if (ios && !standalone) {
        document.querySelectorAll('[data-install-ios]').forEach((el) => el.classList.remove('hidden'));
    }
}
