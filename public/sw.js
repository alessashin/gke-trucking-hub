/**
 * GKE Field Driver PWA Service Worker
 * - Versioned precache for core shell & offline-resilient CDN assets
 * - Network-first with cache fallback for /driver/pwa navigation & GET APIs
 * - Stale-while-revalidate for static assets & OSM map tiles
 * - Never intercepts non-GET mutations or SSE streams (handled by IndexedDB queues)
 */

const SHELL_CACHE = 'gke-driver-shell-v5';
const RUNTIME_CACHE = 'gke-driver-runtime-v5';
const TILE_CACHE = 'gke-driver-tiles-v5';
const ALL_CACHES = [SHELL_CACHE, RUNTIME_CACHE, TILE_CACHE];

const PRECACHE_CORE = [
    '/manifest.webmanifest',
    '/images/cleangkelogo.png',
    '/cleangkelogo.png',
    '/driver/login'
];

const PRECACHE_OPTIONAL_CDN = [
    'https://cdn.tailwindcss.com',
    'https://cdn.jsdelivr.net/npm/alpinejs@3.13.8/dist/cdn.min.js',
    'https://unpkg.com/lucide@latest',
    'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
    'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js'
];

self.addEventListener('install', (event) => {
    event.waitUntil((async () => {
        const cache = await caches.open(SHELL_CACHE);
        // Core local assets: add individually so one failure never breaks installation
        await Promise.allSettled(
            PRECACHE_CORE.map((url) => {
                const absUrl = new URL(url, self.location.origin).href;
                return fetch(new Request(absUrl, { credentials: 'same-origin' }))
                    .then((res) => (res && res.ok ? cache.put(absUrl, res) : null))
                    .catch(() => null);
            })
        );
        // Optional external CDN assets: best-effort warm cache for zero-signal reloads
        await Promise.allSettled(
            PRECACHE_OPTIONAL_CDN.map((url) =>
                fetch(new Request(url, { mode: 'no-cors' }))
                    .then((res) => (res ? cache.put(url, res) : null))
                    .catch(() => null)
            )
        );
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(
            keys.filter((k) => !ALL_CACHES.includes(k)).map((k) => caches.delete(k))
        );
        await self.clients.claim();
    })());
});

function isCacheableApiGet(pathname) {
    return (
        pathname === '/api/v1/routes/active' ||
        pathname === '/api/v1/weather' ||
        pathname === '/api/chat/channels'
    );
}

function isStaticAsset(url) {
    const p = url.pathname;
    if (p.startsWith('/assets/') || p.startsWith('/uploads/') || p.startsWith('/images/') || p === '/cleangkelogo.png' || p === '/gkelogo.jpg' || p === '/manifest.webmanifest' || p === '/manifest.json') {
        return true;
    }
    return (
        url.hostname.includes('cdn.tailwindcss.com') ||
        url.hostname.includes('cdn.jsdelivr.net') ||
        url.hostname.includes('unpkg.com')
    );
}

function isMapTile(url) {
    return url.hostname.endsWith('tile.openstreetmap.org');
}

async function networkFirst(request, cacheName, offlineJsonFallback = null) {
    const cache = await caches.open(cacheName);
    try {
        const res = await fetch(request);
        if (res && res.ok && res.type !== 'opaque' && res.type !== 'error') {
            try { await cache.put(request, res.clone()); } catch (_) {}
        }
        return res;
    } catch (_) {
        const cached = await cache.match(request);
        if (cached) return cached;
        if (offlineJsonFallback) {
            return new Response(JSON.stringify(offlineJsonFallback), {
                status: 503,
                headers: { 'Content-Type': 'application/json; charset=utf-8' }
            });
        }
        return new Response('Offline — cached shell unavailable. Reconnect once to cache this page.', {
            status: 503,
            headers: { 'Content-Type': 'text/plain; charset=utf-8' }
        });
    }
}

async function staleWhileRevalidate(request, cacheName) {
    const cache = await caches.open(cacheName);
    const cached = await cache.match(request);
    const networkPromise = fetch(request)
        .then((res) => {
            if (res && (res.ok || res.type === 'opaque')) {
                cache.put(request, res.clone()).catch(() => {});
            }
            return res;
        })
        .catch(() => null);

    if (cached) {
        return cached;
    }
    const fresh = await networkPromise;
    if (fresh) return fresh;
    return new Response('', { status: 504 });
}

self.addEventListener('fetch', (event) => {
    const req = event.request;
    // Never intercept mutations (POST/PATCH/PUT/DELETE) — handled by IndexedDB offline queues
    if (req.method !== 'GET') return;

    const url = new URL(req.url);
    // Never intercept health checks, SSE streams, auth endpoints, or OSRM routing (PWA has straight-line fallback)
    if (
        url.pathname === '/health' ||
        url.pathname === '/api/chat/stream' ||
        url.pathname.startsWith('/api/v1/auth/') ||
        url.hostname.includes('router.project-osrm.org')
    ) {
        return;
    }

    // 1. Driver PWA & Driver Login page navigations: Network-First with cached shell fallback
    if (req.mode === 'navigate' && (url.pathname === '/driver/pwa' || url.pathname === '/driver/login')) {
        event.respondWith(networkFirst(req, SHELL_CACHE));
        return;
    }

    // 2. Cacheable GET APIs for offline fallback
    if (url.origin === self.location.origin && isCacheableApiGet(url.pathname)) {
        event.respondWith(
            networkFirst(req, RUNTIME_CACHE, {
                offline: true,
                error: 'Offline — using local IndexedDB fallback'
            })
        );
        return;
    }

    // 3. OpenStreetMap map tiles: Stale-while-revalidate for previously visited school areas
    if (isMapTile(url)) {
        event.respondWith(staleWhileRevalidate(req, TILE_CACHE));
        return;
    }

    // 4. Static local & CDN assets: Stale-while-revalidate
    if (isStaticAsset(url)) {
        event.respondWith(staleWhileRevalidate(req, SHELL_CACHE));
    }
});
