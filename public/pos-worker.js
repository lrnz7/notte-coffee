// Only public assets enter Cache Storage. Receipts, sessions and POS HTML stay on the server.
const cacheName = 'notte-offline-v2.2.0';
const assets = ['/pos-offline.html','/js/pos-offline-sync.js','/js/pos-offline-page.js'];
self.addEventListener('install', event => event.waitUntil(caches.open(cacheName).then(cache => cache.addAll(assets))));
self.addEventListener('activate', event => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', event => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || url.origin !== self.location.origin) return;
    if (url.pathname === '/admin/pos' && event.request.mode === 'navigate') {
        event.respondWith(fetch(event.request).catch(() => caches.match('/pos-offline.html')));
    } else if (assets.includes(url.pathname)) {
        event.respondWith(caches.match(event.request).then(hit => hit || fetch(event.request)));
    }
});
