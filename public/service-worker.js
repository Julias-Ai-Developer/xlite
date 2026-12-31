const CACHE_NAME = 'xlite-offline-v1';
const OFFLINE_ASSETS = ['/offline.html', '/icons/icon-192.png'];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => cache.addAll(OFFLINE_ASSETS)),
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
            fetch(request).catch(
                async () =>
                    (await caches.open(CACHE_NAME)).match('/offline.html') ??
                    new Response('Connect to the internet to use XLite.', {
                        status: 503,
                        headers: { 'Content-Type': 'text/plain' },
                    }),
            ),
        );
    } else if (new URL(request.url).pathname === '/icons/icon-192.png') {
        event.respondWith(
            fetch(request).catch(async () =>
                (await caches.open(CACHE_NAME)).match('/icons/icon-192.png'),
            ),
        );
    }
});
