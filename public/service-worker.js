const CACHE = 'gi-static-v2';
const SHELL = ['/offline', '/favicon.ico', '/manifest.webmanifest'];
self.addEventListener('install', event => event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(SHELL))));
self.addEventListener('activate', event => event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(key => key !== CACHE).map(key => caches.delete(key))))));
self.addEventListener('fetch', event => {
    const request = event.request; const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== location.origin || url.pathname.includes('/admin') || url.pathname.includes('/login') || url.pathname.includes('/logout') || url.pathname.includes('/offline-data') || url.pathname.includes('/timbra') || request.headers.get('accept')?.includes('application/json')) return;
    if (request.mode === 'navigate') { event.respondWith(fetch(request).catch(() => caches.match('/offline'))); return; }
    if (['style', 'script', 'font', 'image'].includes(request.destination)) event.respondWith(caches.match(request).then(cached => cached || fetch(request).then(response => { if (response.ok) caches.open(CACHE).then(cache => cache.put(request, response.clone())); return response; })));
});
