import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { runInNewContext } from 'node:vm';
import test from 'node:test';

void test('manifest has standalone display and required install icons', async () => {
    const manifest = JSON.parse(
        await readFile('public/manifest.webmanifest', 'utf8'),
    );
    assert.equal(manifest.display, 'standalone');
    assert.equal(manifest.start_url, '/');
    for (const size of ['192x192', '512x512']) {
        const icon = manifest.icons.find(
            (entry) => entry.sizes === size && entry.purpose === 'any',
        );
        assert.ok(icon);
        assert.ok((await readFile(`public${icon.src}`)).length > 0);
    }
    assert.ok(manifest.icons.some((entry) => entry.purpose === 'maskable'));
});

void test('service worker caches only public offline assets and uses network for private pages', async () => {
    const handlers = {};
    const added = [];
    const deleted = [];
    const offline = new Response('offline fallback');
    const icon = new Response('public icon');
    let missingFallback = false;
    const cache = {
        addAll: async (assets) => {
            added.push(...assets);
        },
        match: async (key) =>
            key === '/offline.html' && !missingFallback
                ? offline
                : key === '/icons/icon-192.png'
                  ? icon
                  : undefined,
    };
    const caches = {
        open: async () => cache,
        keys: async () => [
            'xlite-offline-v0',
            'xlite-offline-v1',
            'another-app',
        ],
        delete: async (name) => {
            deleted.push(name);
        },
    };
    let failNetwork = false;
    const self = {
        addEventListener: (name, handler) => {
            handlers[name] = handler;
        },
        location: { origin: 'https://xlite.test' },
        clients: { claim: async () => {} },
        skipWaiting: async () => {},
    };
    runInNewContext(await readFile('public/service-worker.js', 'utf8'), {
        self,
        caches,
        URL,
        Response,
        fetch: async () => {
            if (failNetwork) throw new TypeError('offline');
            return new Response('fresh private data');
        },
    });
    let pending = Promise.resolve();
    handlers.install({
        waitUntil: (promise) => {
            pending = promise;
        },
    });
    await pending;
    assert.deepEqual(added, ['/offline.html', '/icons/icon-192.png']);
    handlers.activate({
        waitUntil: (promise) => {
            pending = promise;
        },
    });
    await pending;
    assert.deepEqual(deleted, ['xlite-offline-v0', 'xlite-offline-v1']);
    const request = {
        method: 'GET',
        url: 'https://xlite.test/dashboard',
        mode: 'navigate',
    };
    let response = Promise.resolve(new Response());
    handlers.fetch({
        request,
        respondWith: (promise) => {
            response = promise;
        },
    });
    assert.equal(await (await response).text(), 'fresh private data');
    failNetwork = true;
    handlers.fetch({
        request,
        respondWith: (promise) => {
            response = promise;
        },
    });
    assert.equal(await (await response).text(), 'offline fallback');
    missingFallback = true;
    handlers.fetch({
        request,
        respondWith: (promise) => {
            response = promise;
        },
    });
    assert.equal((await response).status, 503);
    assert.match(await (await response).text(), /Connect to the internet/);
    let intercepted = false;
    handlers.fetch({
        request: { ...request, method: 'POST' },
        respondWith: () => {
            intercepted = true;
        },
    });
    handlers.fetch({
        request: { ...request, mode: 'cors' },
        respondWith: () => {
            intercepted = true;
        },
    });
    handlers.fetch({
        request: { ...request, url: 'https://other.example/' },
        respondWith: () => {
            intercepted = true;
        },
    });
    assert.equal(intercepted, false);
});
