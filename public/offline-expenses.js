(() => {
    'use strict';
    const contextKey = 'xlite-offline-context';
    const entryPrefix = 'xlite-offline-entry:';
    let syncing = false;

    function context() {
        try {
            return JSON.parse(localStorage.getItem(contextKey) || 'null');
        } catch {
            return null;
        }
    }
    function entries(userId) {
        const result = [];
        for (let i = 0; i < localStorage.length; i++) {
            const key = localStorage.key(i);
            if (!key || !key.startsWith(entryPrefix)) continue;
            try {
                const entry = JSON.parse(localStorage.getItem(key));
                if (entry && entry.user_id === userId) result.push(entry);
            } catch {
                /* Keep unreadable entries rather than deleting them. */
            }
        }
        return result;
    }
    async function sync() {
        if (syncing || !navigator.onLine) return;
        if (navigator.locks) {
            return navigator.locks.request(
                'xlite-offline-sync',
                { ifAvailable: true },
                async (lock) => {
                    if (lock) await runSync();
                },
            );
        }
        return runSync();
    }
    async function runSync() {
        if (syncing || !navigator.onLine) return;
        syncing = true;
        window.dispatchEvent(new Event('xlite-sync-start'));
        try {
            const response = await fetch('/offline-expenses/context', {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                credentials: 'same-origin',
            });
            if (
                !response.ok ||
                !response.headers
                    .get('content-type')
                    ?.includes('application/json')
            ) {
                window.dispatchEvent(
                    new CustomEvent('xlite-sync-error', {
                        detail: 'Unable to verify your session or connect to the server.',
                    }),
                );
                return;
            }
            const current = await response.json();
            delete document.documentElement.dataset.offlineShell;
            window.dispatchEvent(new Event('xlite-connection-restored'));
            const { csrf, ...saved } = current;
            const old = context();
            if (old && old.user.id !== current.user.id)
                localStorage.removeItem('xlite-offline-page');
            try {
                const snapshot = JSON.parse(
                    localStorage.getItem('xlite-offline-page') || 'null',
                );
                let accessChanged = false;
                if (
                    snapshot &&
                    Array.isArray(current.visible_expense_household_ids) &&
                    !current.visible_expense_household_ids.includes(
                        snapshot.page?.props?.household?.id,
                    )
                ) {
                    localStorage.removeItem('xlite-offline-page');
                    accessChanged = true;
                } else if (snapshot && current.item_access) {
                    const allowed =
                        current.item_access[
                            String(snapshot.page?.props?.household?.id)
                        ];
                    const shownItems = snapshot.page?.props?.items ?? [];
                    const entries = (
                        snapshot.page?.props?.expenses?.data ?? []
                    ).flatMap((group) => group.entries ?? []);
                    if (
                        Array.isArray(allowed) &&
                        (shownItems.some(
                            (item) => !allowed.includes(item.id),
                        ) ||
                            entries.some(
                                (entry) =>
                                    !allowed.includes(entry.expense_item_id),
                            ))
                    ) {
                        localStorage.removeItem('xlite-offline-page');
                        accessChanged = true;
                    }
                }
                if (accessChanged)
                    window.dispatchEvent(
                        new CustomEvent('xlite-access-changed', {
                            detail: snapshot.page?.props?.household?.id,
                        }),
                    );
            } catch {
                /* Keep unreadable local data untouched. */
            }
            localStorage.setItem(contextKey, JSON.stringify(saved));
            for (const entry of entries(current.user.id)) {
                let result;
                try {
                    result = await fetch('/offline-expenses', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                        },
                        body: JSON.stringify(entry),
                    });
                } catch {
                    window.dispatchEvent(
                        new CustomEvent('xlite-sync-error', {
                            detail: 'Could not send pending expenses.',
                        }),
                    );
                    break;
                }
                if (result.ok) {
                    localStorage.removeItem(entryPrefix + entry.id);
                } else if ([403, 409, 422].includes(result.status)) {
                    const body = await result.json().catch(() => ({}));
                    entry.error =
                        body.message || 'This expense needs your attention.';
                    localStorage.setItem(
                        entryPrefix + entry.id,
                        JSON.stringify(entry),
                    );
                } else {
                    window.dispatchEvent(
                        new CustomEvent('xlite-sync-error', {
                            detail: 'The server could not sync pending expenses.',
                        }),
                    );
                    break;
                }
            }
            window.dispatchEvent(new Event('xlite-offline-updated'));
        } catch {
            window.dispatchEvent(
                new CustomEvent('xlite-sync-error', {
                    detail: 'Could not connect to the server.',
                }),
            );
            window.dispatchEvent(new Event('xlite-connection-failed'));
            /* Keep all unsent entries for the next attempt. */
        } finally {
            syncing = false;
            window.dispatchEvent(new Event('xlite-sync-end'));
        }
    }
    function showOfflinePage() {
        const form = document.getElementById('offline-form');
        if (!form) return;
        const message = document.getElementById('offline-message');
        const pending = document.getElementById('offline-pending');
        const householdSelect = form.elements.namedItem('household');
        const itemSelect = form.elements.namedItem('item');
        const saved = context();
        if (!saved) {
            form.hidden = true;
            message.textContent =
                'Connect and sign in first to prepare your households and expense items for offline use.';
            return;
        }
        form.hidden = !saved.households.length;
        message.textContent = saved.households.length
            ? `Signed in as ${saved.user.name}. Expenses are stored on this device until they sync. Only existing items can be selected offline.`
            : `Signed in as ${saved.user.name}. No households currently allow you to add expenses. Pending entries remain on this device.`;
        const previous = householdSelect.value;
        householdSelect.replaceChildren();
        for (const household of saved.households)
            householdSelect.add(
                new Option(
                    `${household.name} (${household.currency})`,
                    household.id,
                ),
            );
        if (saved.households.some((h) => String(h.id) === previous))
            householdSelect.value = previous;
        function fillItems() {
            const household = saved.households.find(
                (h) => String(h.id) === householdSelect.value,
            );
            const selectedItem = itemSelect.value;
            itemSelect.replaceChildren(new Option('Select an item', ''));
            for (const item of household?.items || [])
                itemSelect.add(new Option(item.name, item.id));
            if (
                household?.items.some(
                    (item) => String(item.id) === selectedItem,
                )
            )
                itemSelect.value = selectedItem;
        }
        fillItems();
        householdSelect.onchange = fillItems;
        const now = new Date();
        if (!form.elements.date.value)
            form.elements.date.value = `${String(now.getDate()).padStart(2, '0')}/${String(now.getMonth() + 1).padStart(2, '0')}/${now.getFullYear()}`;
        form.onsubmit = (event) => {
            event.preventDefault();
            const household = saved.households.find(
                (h) => String(h.id) === householdSelect.value,
            );
            const item = household?.items.find(
                (i) => String(i.id) === itemSelect.value,
            );
            const dateParts = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(
                form.elements.date.value,
            );
            const day = Number(dateParts?.[1]);
            const month = Number(dateParts?.[2]);
            const year = Number(dateParts?.[3]);
            const leap =
                year % 4 === 0 && (year % 100 !== 0 || year % 400 === 0);
            const days = [
                31,
                leap ? 29 : 28,
                31,
                30,
                31,
                30,
                31,
                31,
                30,
                31,
                30,
                31,
            ];
            if (
                !dateParts ||
                year < 1 ||
                month < 1 ||
                month > 12 ||
                day < 1 ||
                day > days[month - 1]
            ) {
                message.textContent =
                    'Enter a valid date in dd/mm/yyyy format.';
                return;
            }
            const isoDate = `${dateParts[3]}-${dateParts[2]}-${dateParts[1]}`;
            const amount = form.elements.amount.value.trim().replace(/,/g, '');
            const match = /^(0|[1-9][0-9]*)(?:\.([0-9]+))?$/.exec(amount);
            if (
                !item ||
                !match ||
                (match[2] || '').length > household.digits ||
                !/[1-9]/.test(amount) ||
                (
                    match[1] + (match[2] || '').padEnd(household.digits, '0')
                ).replace(/^0+/, '').length > 15
            ) {
                message.textContent =
                    'Select an item and enter a valid positive amount for this currency.';
                return;
            }
            try {
                const id = crypto.randomUUID();
                const entry = {
                    id,
                    user_id: saved.user.id,
                    household_id: household.id,
                    household_name: household.name,
                    expense_item_id: item.id,
                    item_name: item.name,
                    currency: household.currency,
                    amount,
                    expense_date: isoDate,
                    notes: form.elements.notes.value,
                };
                localStorage.setItem(entryPrefix + id, JSON.stringify(entry));
                form.elements.amount.value = '';
                form.elements.notes.value = '';
                showOfflinePage();
                void sync();
            } catch {
                message.textContent =
                    'Could not save on this device. Check browser storage and try again.';
            }
        };
        pending.replaceChildren();
        const queued = entries(saved.user.id);
        const heading = document.createElement('h2');
        heading.textContent = `Waiting to sync (${queued.length})`;
        pending.append(heading);
        for (const entry of queued) {
            const row = document.createElement('p');
            row.textContent = `${entry.household_name} · ${entry.item_name} · ${entry.currency} ${entry.amount} · ${entry.expense_date.split('-').reverse().join('/')}${entry.error ? ` — ${entry.error}` : ''} `;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.textContent = 'Remove';
            remove.onclick = () => {
                if (
                    window.confirm(
                        'Remove this unsynced expense from this device?',
                    )
                ) {
                    localStorage.removeItem(entryPrefix + entry.id);
                    showOfflinePage();
                }
            };
            row.append(remove);
            pending.append(row);
        }
    }
    window.addEventListener('xlite-offline-updated', showOfflinePage);
    window.addEventListener('online', () => {
        void sync();
    });
    window.addEventListener('xlite-sync-request', () => {
        void sync();
    });
    showOfflinePage();
    void sync();
    window.setInterval(() => {
        void sync();
    }, 30000);
})();
