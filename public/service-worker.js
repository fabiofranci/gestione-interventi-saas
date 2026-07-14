const CACHE = 'gi-static-v3';
const SHELL = [
    '/offline',
    '/manifest.webmanifest',
    '/images/brand/logo.svg',
    '/images/brand/logo-white.svg',
    '/images/brand/logo-mark.svg',
    '/images/brand/favicon.svg',
    '/images/brand/favicon-32.png',
    '/images/brand/apple-touch-icon.png',
    '/images/brand/pwa-192.png',
    '/images/brand/pwa-512.png',
    '/images/brand/pwa-maskable-192.png',
    '/images/brand/pwa-maskable-512.png',
];

async function cacheApplicationShell() {
    const cache = await caches.open(CACHE);
    await cache.addAll(SHELL);

    try {
        const response = await fetch('/build/manifest.json', { cache: 'no-store' });
        if (!response.ok) return;

        const manifest = await response.json();
        const assets = [
            manifest['resources/css/operator.css']?.file,
            manifest['resources/js/operator-offline.js']?.file,
            ...(manifest['resources/js/operator-offline.js']?.css ?? []),
        ].filter(Boolean).map(asset => `/build/${asset}`);

        if (assets.length) await cache.addAll(assets);

        const fontResponse = await fetch('/build/fonts-manifest.json', { cache: 'no-store' });
        if (fontResponse.ok) {
            const fontManifest = await fontResponse.json();
            const fontAssets = [
                fontManifest.style?.file,
                ...(fontManifest.preloads ?? []).map(font => font.file),
            ].filter(Boolean).map(asset => `/build/${asset}`);

            if (fontAssets.length) await cache.addAll(fontAssets);
        }
    } catch {
        // La shell di base resta disponibile anche durante un deploy senza build Vite.
    }
}

self.addEventListener('install', event => {
    event.waitUntil(cacheApplicationShell());
});

self.addEventListener('activate', event => {
    event.waitUntil(caches.keys().then(keys => Promise.all(
        keys.filter(key => key !== CACHE).map(key => caches.delete(key)),
    )));
});

self.addEventListener('fetch', event => {
    const request = event.request;
    const url = new URL(request.url);
    const sensitivePath = url.pathname.includes('/admin')
        || url.pathname.includes('/login')
        || url.pathname.includes('/logout')
        || url.pathname.includes('/offline-data')
        || url.pathname.includes('/offline-attendance')
        || url.pathname.includes('/timbra');

    if (request.method !== 'GET'
        || url.origin !== location.origin
        || sensitivePath
        || request.headers.get('accept')?.includes('application/json')) return;

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match('/offline')));

        return;
    }

    if (['style', 'script', 'font', 'image'].includes(request.destination)) {
        event.respondWith(caches.match(request).then(cached => cached || fetch(request).then(response => {
            if (response.ok) caches.open(CACHE).then(cache => cache.put(request, response.clone()));

            return response;
        })));
    }
});
