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
            key === '/offline-app.html' && !missingFallback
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
            'xlite-offline-v2',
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
    assert.deepEqual(added, [
        '/offline.html',
        '/offline-app.html',
        '/offline-app.js',
        '/offline-expenses.js',
        '/icons/icon-192.png',
    ]);
    handlers.activate({
        waitUntil: (promise) => {
            pending = promise;
        },
    });
    await pending;
    assert.deepEqual(deleted, [
        'xlite-offline-v0',
        'xlite-offline-v1',
        'xlite-offline-v2',
    ]);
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

void test('offline queue only syncs entries for the signed-in user and keeps rejected entries', async () => {
    const stored = new Map();
    const storage = {
        get length() {
            return stored.size;
        },
        key: (index) => [...stored.keys()][index] ?? null,
        getItem: (key) => stored.get(key) ?? null,
        setItem: (key, value) => stored.set(key, value),
        removeItem: (key) => stored.delete(key),
    };
    const entry = (id, user) => ({ id, user_id: user });
    storage.setItem('xlite-offline-entry:one', JSON.stringify(entry('one', 1)));
    storage.setItem('xlite-offline-entry:two', JSON.stringify(entry('two', 1)));
    storage.setItem(
        'xlite-offline-entry:other',
        JSON.stringify(entry('other', 2)),
    );
    const posted = [];
    const listeners = {};
    const events = [];
    const window = {
        addEventListener(name, callback) {
            listeners[name] = callback;
        },
        dispatchEvent(event) {
            events.push(event.type);
        },
        setInterval() {},
    };
    runInNewContext(await readFile('public/offline-expenses.js', 'utf8'), {
        localStorage: storage,
        window,
        navigator: { onLine: true },
        document: {
            getElementById: () => null,
            documentElement: { dataset: {} },
        },
        Event,
        fetch: async (url, options) => {
            if (url.endsWith('/context'))
                return new Response(
                    JSON.stringify({
                        user: { id: 1 },
                        households: [],
                        csrf: 'token',
                    }),
                    { headers: { 'content-type': 'application/json' } },
                );
            const data = JSON.parse(options.body);
            posted.push(data.id);
            return data.id === 'one'
                ? new Response('{}', { status: 200 })
                : new Response(
                      JSON.stringify({ message: 'Currency changed' }),
                      { status: 409 },
                  );
        },
    });
    await new Promise((resolve) => setTimeout(resolve, 50));
    assert.deepEqual(posted, ['one', 'two']);
    assert.equal(storage.getItem('xlite-offline-entry:one'), null);
    assert.equal(
        JSON.parse(storage.getItem('xlite-offline-entry:two')).error,
        'Currency changed',
    );
    assert.notEqual(storage.getItem('xlite-offline-entry:other'), null);
    assert.ok(events.includes('xlite-sync-start'));
    assert.ok(events.includes('xlite-sync-end'));
    listeners['xlite-sync-request']();
    await new Promise((resolve) => setTimeout(resolve, 50));
    assert.deepEqual(posted, ['one', 'two', 'two']);
});

void test('offline form saves a valid entry locally with its original account and household', async () => {
    const saved = {
        user: { id: 7, name: 'Member' },
        households: [
            {
                id: 3,
                name: 'Home',
                currency: 'UGX',
                digits: 0,
                items: [{ id: 9, name: 'Water' }],
            },
        ],
    };
    const stored = new Map([['xlite-offline-context', JSON.stringify(saved)]]);
    const storage = {
        get length() {
            return stored.size;
        },
        key: (i) => [...stored.keys()][i] ?? null,
        getItem: (key) => stored.get(key) ?? null,
        setItem: (key, value) => stored.set(key, value),
        removeItem: (key) => stored.delete(key),
    };
    const select = () => ({
        value: '',
        replaceChildren(...children) {
            this.options = children;
            this.value = children[0]?.value ?? '';
        },
        add(option) {
            this.options ||= [];
            this.options.push(option);
            if (!this.value) this.value = String(option.value);
        },
    });
    const household = select();
    const item = select();
    const fields = {
        amount: { value: '' },
        date: { value: '' },
        notes: { value: '' },
        namedItem: (name) => ({ household, item })[name],
    };
    const form = { elements: fields, hidden: true };
    const node = () => ({ textContent: '', replaceChildren() {}, append() {} });
    const message = node();
    const pending = node();
    const document = {
        documentElement: { dataset: {} },
        getElementById: (id) =>
            ({
                'offline-form': form,
                'offline-message': message,
                'offline-pending': pending,
            })[id],
        createElement: node,
    };
    runInNewContext(await readFile('public/offline-expenses.js', 'utf8'), {
        localStorage: storage,
        document,
        navigator: { onLine: false },
        window: { addEventListener() {}, dispatchEvent() {}, setInterval() {} },
        Option: function (text, value) {
            this.text = text;
            this.value = String(value);
        },
        crypto: { randomUUID: () => 'test-id' },
    });
    item.value = '9';
    fields.amount.value = '20,000';
    fields.notes.value = 'Paid in cash';
    form.onsubmit({ preventDefault() {} });
    const queued = JSON.parse(stored.get('xlite-offline-entry:test-id'));
    assert.equal(queued.user_id, 7);
    assert.equal(queued.household_id, 3);
    assert.equal(queued.expense_item_id, 9);
    assert.equal(queued.amount, '20000');
    assert.equal(queued.notes, 'Paid in cash');
});

void test('offline shell starts the saved Expenses app only for the matching account', async () => {
    const script = await readFile('public/offline-app.js', 'utf8');
    function start(contextId) {
        const nodes = [];
        const unavailable = { hidden: true };
        const data = {
            page: {
                component: 'Expenses',
                props: { auth: { user: { id: 1 } } },
            },
            scripts: ['/build/assets/app.js'],
            styles: ['/build/assets/app.css'],
        };
        const storage = new Map([
            ['xlite-offline-page', JSON.stringify(data)],
            [
                'xlite-offline-context',
                JSON.stringify({ user: { id: contextId } }),
            ],
        ]);
        const document = {
            documentElement: { dataset: {} },
            head: { append: (element) => nodes.push(element) },
            createElement: () => ({ dataset: {} }),
            getElementById: () => unavailable,
        };
        let path = '';
        runInNewContext(script, {
            document,
            localStorage: { getItem: (key) => storage.get(key) ?? null },
            history: {
                replaceState: (_state, _title, url) => {
                    path = url;
                },
            },
        });
        return { nodes, unavailable, path };
    }
    const valid = start(1);
    assert.equal(valid.path, '/expenses');
    assert.equal(valid.nodes.length, 3);
    assert.equal(valid.nodes[0].dataset.page, 'app');
    assert.equal(valid.nodes[2].src, '/build/assets/app.js');
    const differentAccount = start(2);
    assert.equal(differentAccount.nodes.length, 0);
    assert.equal(differentAccount.unavailable.hidden, false);
});

void test('reconnecting invalidates an offline snapshot containing newly restricted items', async () => {
    const data = new Map([
        ['xlite-offline-context', JSON.stringify({ user: { id: 1 } })],
        [
            'xlite-offline-page',
            JSON.stringify({
                page: {
                    props: {
                        household: { id: 4 },
                        items: [{ id: 5 }, { id: 6 }],
                        expenses: { data: [] },
                    },
                },
            }),
        ],
    ]);
    const events = [];
    const storage = {
        get length() {
            return data.size;
        },
        key: (index) => [...data.keys()][index] ?? null,
        getItem: (key) => data.get(key) ?? null,
        setItem: (key, value) => data.set(key, value),
        removeItem: (key) => data.delete(key),
    };
    class LocalEvent {
        constructor(type, options = {}) {
            this.type = type;
            this.detail = options.detail;
        }
    }
    runInNewContext(await readFile('public/offline-expenses.js', 'utf8'), {
        localStorage: storage,
        window: {
            addEventListener() {},
            setInterval() {},
            dispatchEvent: (event) => events.push(event),
        },
        navigator: { onLine: true },
        document: {
            getElementById: () => null,
            documentElement: { dataset: {} },
        },
        Event: LocalEvent,
        CustomEvent: LocalEvent,
        fetch: async () =>
            new Response(
                JSON.stringify({
                    user: { id: 1 },
                    households: [],
                    visible_expense_household_ids: [4],
                    item_access: { 4: [5] },
                    csrf: 'token',
                }),
                { headers: { 'content-type': 'application/json' } },
            ),
    });
    await new Promise((resolve) => setTimeout(resolve, 50));
    assert.equal(storage.getItem('xlite-offline-page'), null);
    assert.ok(
        events.some(
            (event) =>
                event.type === 'xlite-access-changed' && event.detail === 4,
        ),
    );
});
