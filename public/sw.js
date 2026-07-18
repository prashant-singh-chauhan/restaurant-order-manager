// DineSync guest PWA service worker.
// Goal: the table can still browse the menu when the venue Wi-Fi drops. The menu
// is cached network-first (so a fresh copy wins when online, the last copy when
// offline); hashed build assets are cached-first; ordering/paying always needs
// the network and is never served stale.

const CACHE = 'dinesync-v1';
const MENU_URL = '/api/guest/menu';

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))),
        ).then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    // The menu: network-first, fall back to the last cached copy offline.
    if (url.pathname === MENU_URL) {
        event.respondWith(
            fetch(request)
                .then((response) => {
                    const copy = response.clone();
                    caches.open(CACHE).then((cache) => cache.put(request, copy));
                    return response;
                })
                .catch(() => caches.match(request)),
        );
        return;
    }

    // Hashed build assets never change under a URL: cache-first.
    if (url.pathname.startsWith('/build/')) {
        event.respondWith(
            caches.match(request).then((cached) => cached || fetch(request).then((response) => {
                const copy = response.clone();
                caches.open(CACHE).then((cache) => cache.put(request, copy));
                return response;
            })),
        );
    }
});
