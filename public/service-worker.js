const workerUrl = new URL(self.location.href);
const tenant = workerUrl.searchParams.get('tenant') ?? '';
const version = workerUrl.searchParams.get('version') ?? 'dev';
const validTenant = /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(tenant);
const cachePrefix = `gi-operator-${tenant}-`;
const cacheName = `${cachePrefix}${version}`;
const operatorPath = `/t/${tenant}/operatore`;
const shell = [
    '/offline',
    '/images/brand/logo.svg',
    '/images/brand/logo-white.svg',
    '/images/brand/logo-mark.svg',
    '/images/brand/favicon.svg',
    '/images/brand/favicon-32.png',
    '/images/brand/apple-touch-icon.png',
    '/images/brand/icon-192.png',
    '/images/brand/icon-512.png',
    '/images/brand/icon-maskable-192.png',
    '/images/brand/icon-maskable-512.png',
];

async function cacheApplicationShell() {
    if (!validTenant) return;

    const cache = await caches.open(cacheName);
    await cache.addAll(shell);

    try {
        const response = await fetch('/build/manifest.json', { cache: 'no-store' });
        if (!response.ok) return;

        const manifest = await response.json();
        const entries = ['resources/css/operator.css', 'resources/js/operator-offline.js', 'resources/js/operator-pwa.js'];
        const assets = entries.flatMap(entry => [
            manifest[entry]?.file,
            ...(manifest[entry]?.css ?? []),
        ]).filter(Boolean).map(asset => `/build/${asset}`);

        if (assets.length) await cache.addAll([...new Set(assets)]);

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
        // Gli asset essenziali restano disponibili anche durante un deploy incompleto.
    }
}

self.addEventListener('install', event => {
    event.waitUntil(cacheApplicationShell());
});

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys
            .filter(key => (key.startsWith(cachePrefix) && key !== cacheName) || key === 'gi-static-v3')
            .map(key => caches.delete(key)));
        await self.clients.claim();
    })());
});

self.addEventListener('message', event => {
    if (event.data?.type === 'SKIP_WAITING') self.skipWaiting();
});

self.addEventListener('fetch', event => {
    const request = event.request;
    const url = new URL(request.url);
    const isOperatorRequest = url.pathname === operatorPath || url.pathname.startsWith(`${operatorPath}/`);
    const isSafeStaticAsset = (url.pathname.startsWith('/build/') || url.pathname.startsWith('/images/brand/'))
        && ['style', 'script', 'font', 'image'].includes(request.destination);
    const sensitivePath = url.pathname.includes('/admin')
        || url.pathname.includes('/login')
        || url.pathname.includes('/logout')
        || url.pathname.includes('/offline-data')
        || url.pathname.includes('/offline-attendance')
        || url.pathname.includes('/credentials/')
        || url.pathname.includes('/timbratura-libera')
        || url.pathname.includes('/timbra');

    if (!validTenant
        || request.method !== 'GET'
        || url.origin !== self.location.origin
        || sensitivePath
        || request.headers.get('accept')?.includes('application/json')) return;

    if (request.mode === 'navigate' && isOperatorRequest) {
        event.respondWith(fetch(request, { cache: 'no-store' }).catch(async () => {
            const cache = await caches.open(cacheName);

            return cache.match('/offline');
        }));

        return;
    }

    if (isSafeStaticAsset) {
        event.respondWith(caches.open(cacheName).then(cache => cache.match(request).then(cached => cached || fetch(request).then(response => {
            if (response.ok) cache.put(request, response.clone());

            return response;
        }))));
    }
});
