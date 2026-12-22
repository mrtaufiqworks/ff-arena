/*
 * FF ARENA service worker (spec §35).
 * Caches ONLY versioned static assets, icons and the offline page.
 * Authenticated pages, documents, Player Cards, QR credentials and API
 * responses are never cached: every non-static request goes to the network.
 */
const VERSION = 'ffarena-static-v1';
const PRECACHE = ['/offline.html', '/icons/icon-192.png', '/icons/icon-512.png', '/manifest.webmanifest'];

self.addEventListener('install', (e) => {
    e.waitUntil(caches.open(VERSION).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
    e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('message', (e) => {
    if (e.data === 'clear') caches.keys().then((keys) => keys.forEach((k) => caches.delete(k)));
});

self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;

    // Hashed build assets and icons: cache-first (they are immutable).
    if (url.pathname.startsWith('/build/assets/') || url.pathname.startsWith('/icons/')) {
        e.respondWith(caches.match(req).then((hit) => hit || fetch(req).then((res) => {
            if (res.ok) { const copy = res.clone(); caches.open(VERSION).then((c) => c.put(req, copy)); }
            return res;
        })));
        return;
    }

    // Page navigations: network only; show the static offline page when the network fails.
    if (req.mode === 'navigate') {
        e.respondWith(fetch(req).catch(() => caches.match('/offline.html')));
    }
    // Everything else (documents, cards, JSON): default network behaviour, never cached.
});
