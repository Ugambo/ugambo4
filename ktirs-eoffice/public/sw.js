/*
 * KTIRS e-Office service worker: what makes the e-Office installable as an app.
 *
 * Pages are never stored: every page comes fresh from the server, so nothing official stays on
 * the phone or computer, and signing out leaves nothing behind. Only the built styles and scripts
 * (/build/, whose file names change with each release), the icons and the "You are offline" page
 * are kept. When the server cannot be reached, that page is shown instead of the browser's error.
 *
 * Change VERSION when this file or public/offline.html changes, so old copies are dropped.
 */
const VERSION = 'eoffice-v1';
const SCOPE = self.registration.scope;
const OFFLINE_URL = new URL('offline.html', SCOPE).href;
const PRECACHE = [
    OFFLINE_URL,
    new URL('images/ktirs-logo.png', SCOPE).href,
    new URL('icons/icon-192.png', SCOPE).href,
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(VERSION)
            .then((cache) => cache.addAll(PRECACHE.map((url) => new Request(url, { cache: 'reload' }))))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== VERSION).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

// The offline page, with a <base> so its links and picture work whatever page was asked for
async function offlinePage() {
    const cached = await caches.match(OFFLINE_URL);
    if (!cached) return Response.error();
    const html = (await cached.text()).replace('<head>', `<head><base href="${SCOPE}">`);
    return new Response(html, { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    // Pages: always from the network, never stored; the offline page when there is no connection
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(offlinePage));
        return;
    }

    // The offline page's own picture and icons
    if (PRECACHE.includes(url.href)) {
        event.respondWith(caches.match(request).then((hit) => hit || fetch(request)));
        return;
    }

    // Built styles, scripts and fonts, and the icons: kept after the first load
    const path = url.pathname;
    const base = new URL(SCOPE).pathname;
    if (path.startsWith(base + 'build/') || path.startsWith(base + 'icons/')) {
        event.respondWith(
            caches.match(request).then((hit) => hit || fetch(request).then((response) => {
                if (response.ok) {
                    const copy = response.clone();
                    caches.open(VERSION).then((cache) => cache.put(request, copy));
                }
                return response;
            })),
        );
    }
    // Everything else (attachments, PDFs, pictures, searches) goes to the server as usual
});
