const CACHE_NAME = 'xlite-offline-v3';
const OFFLINE_ASSETS = [
    '/offline.html',
    '/offline-expenses.js',
    '/icons/icon-192.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then(async (cache) => {
            await cache.addAll(OFFLINE_ASSETS);
            await self.skipWaiting();
        }),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((names) =>
                Promise.all(
                    names
                        .filter(
                            (name) =>
                                name.startsWith('xlite-offline-') &&
                                name !== CACHE_NAME,
                        )
                        .map((name) => caches.delete(name)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (
        request.method !== 'GET' ||
        new URL(request.url).origin !== self.location.origin
    )
        return;

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(async () => {
                const fallback = await (
                    await caches.open(CACHE_NAME)
                ).match('/offline.html');
                return (
                    fallback ??
                    new Response('Connect to the internet to use XLite.', {
                        status: 503,
                        headers: { 'Content-Type': 'text/plain' },
                    })
                );
            }),
        );
    } else if (OFFLINE_ASSETS.includes(new URL(request.url).pathname)) {
        event.respondWith(
            fetch(request).catch(async () => {
                const icon = await (
                    await caches.open(CACHE_NAME)
                ).match(new URL(request.url).pathname);
                return icon ?? Response.error();
            }),
        );
    }
});
