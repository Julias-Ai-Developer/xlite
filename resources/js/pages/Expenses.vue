<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import InputError from '@/components/InputError.vue';
import DateInput from '@/components/DateInput.vue';
import { formatDate } from '@/lib/date';
import ItemNameSelect from '@/components/ItemNameSelect.vue';
import {
    currencyDigits,
    formatMoney,
    formatAmountInput,
    minorToInput,
    parseAmountInput,
    isAmountInput,
} from '@/lib/money';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Member = { id: number; name: string };
type Expense = {
    id: number;
    amount: string;
    expense_type: string;
    row_key?: string;
    covered_month?: string | null;
    payment_amount?: string;
    covered_month_count?: number;
    bill_allocations?: { month: string; amount: string }[];
    expense_date: string;
    description: string | null;
    notes: string | null;
    payer_id: number | null;
    item_name: string;
    expense_item_id: number | null;
    payer: Member | null;
};
const page = usePage();
const props = defineProps<{
    household: { id: number; name: string; currency: string } | null;
    items: { id: number; name: string }[];
    expenses: {
        data: {
            key: string;
            item_name: string;
            amount: string;
            payment_count?: number;
            entries: Expense[];
        }[];
        links: { url: string | null; label: string; active: boolean }[];
    };
    total: string;
    filters: {
        search?: string;
        period?: string;
        month?: string;
        from?: string;
        to?: string;
    };
}>();
const today = new Date();
const localDate = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
const expense = useForm({
    household_id: props.household?.id ?? 0,
    amount: '',
    expense_date: localDate,
    expense_item_id: '',
    expense_item_name: '',
    notes: '',
});
const filters = useForm({
    search: props.filters.search ?? '',
    period: props.filters.period ?? 'month',
    month: props.filters.month ?? localDate.slice(0, 7),
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});
filters.transform((data) => ({
    ...data,
    from: data.period === 'custom' ? data.from : '',
    to: data.period === 'custom' ? data.to : '',
}));
const precision = computed(() =>
    currencyDigits(props.household?.currency ?? 'UGX', page.props.currencies),
);
type PendingExpense = {
    id: string;
    user_id: number;
    household_id: number;
    household_name: string;
    expense_item_id: number;
    item_name: string;
    currency: string;
    amount: string;
    expense_date: string;
    notes: string;
    error?: string;
};
const pending = ref<PendingExpense[]>([]);
const pendingRemoval = ref<PendingExpense | null>(null);
const pendingError = ref('');
async function removePending() {
    const entry = pendingRemoval.value;
    if (
        !entry ||
        entry.user_id !== page.props.auth.user?.id ||
        entry.household_id !== props.household?.id
    )
        return;
    const remove = () => {
        const key = `xlite-offline-entry:${entry.id}`;
        const current = localStorage.getItem(key);
        if (!current) {
            pendingError.value =
                'This entry has already synced. Refresh the page.';
            return;
        }
        const parsed = JSON.parse(current) as PendingExpense;
        if (
            parsed.user_id !== entry.user_id ||
            parsed.household_id !== entry.household_id
        )
            return;
        localStorage.removeItem(key);
        pendingRemoval.value = null;
        window.dispatchEvent(new Event('xlite-offline-updated'));
    };
    try {
        if (navigator.locks) {
            await navigator.locks.request(
                'xlite-offline-sync',
                { ifAvailable: true },
                (lock) => {
                    if (lock) remove();
                    else
                        pendingError.value =
                            'Sync is running. Try again when it finishes.';
                },
            );
        } else if (!navigator.onLine) remove();
        else
            pendingError.value =
                'Disconnect briefly to remove this entry safely on this browser.';
    } catch {
        pendingError.value = 'Could not remove this entry from this device.';
    }
}

const offline = ref(
    !navigator.onLine ||
        document.documentElement.dataset.offlineShell === 'true',
);
let needsRefresh = false;
function updatePending() {
    const previous = pending.value.length;
    const userId = page.props.auth.user?.id;
    const found: PendingExpense[] = [];
    try {
        for (let i = 0; i < localStorage.length; i++) {
            const key = localStorage.key(i);
            if (!key?.startsWith('xlite-offline-entry:')) continue;
            try {
                const entry = JSON.parse(
                    localStorage.getItem(key) ?? 'null',
                ) as PendingExpense | null;
                if (
                    entry?.user_id === userId &&
                    entry.household_id === props.household?.id &&
                    (page.props.householdAllowedItemIds === null ||
                        (page.props.householdAllowedItemIds ?? []).includes(
                            entry.expense_item_id,
                        ))
                )
                    found.push(entry);
            } catch {
                /* Leave unreadable entries untouched. */
            }
        }
    } catch {
        return;
    }
    pending.value = found;
    if (previous > found.length && navigator.onLine) {
        if (expenseOpen.value) needsRefresh = true;
        else router.reload();
    }
}
function updateConnection() {
    offline.value = !navigator.onLine;
}
function markDisconnected() {
    offline.value = true;
}
function accessChanged(event: Event) {
    if (
        (event as CustomEvent<number>).detail === props.household?.id &&
        navigator.onLine
    )
        window.location.reload();
}
async function prepareOfflinePage() {
    if (
        !navigator.onLine ||
        !page.props.auth.user ||
        !props.household ||
        !('serviceWorker' in navigator)
    )
        return;
    const scripts = [
        ...document.querySelectorAll<HTMLScriptElement>(
            'script[type="module"][src]',
        ),
    ]
        .map((script) => new URL(script.src))
        .filter(
            (url) =>
                url.origin === location.origin &&
                url.pathname.startsWith('/build/assets/'),
        )
        .map((url) => url.pathname);
    const styles = [
        ...document.querySelectorAll<HTMLLinkElement>(
            'link[rel="stylesheet"][href]',
        ),
    ]
        .map((link) => new URL(link.href))
        .filter(
            (url) =>
                url.origin === location.origin &&
                url.pathname.startsWith('/build/assets/'),
        )
        .map((url) => url.pathname);
    if (!scripts.length) return;
    const resources = performance
        .getEntriesByType('resource')
        .map((entry) => new URL(entry.name))
        .filter(
            (url) =>
                url.origin === location.origin &&
                url.pathname.startsWith('/build/assets/'),
        )
        .map((url) => url.pathname);
    try {
        const userId = page.props.auth.user.id;
        const snapshot = JSON.stringify({
            page: {
                component: 'Expenses',
                props: page.props,
                url: '/expenses',
                version: page.version,
            },
            scripts,
            styles,
        });
        await navigator.serviceWorker.ready;
        const cache = await caches.open('xlite-offline-v11');
        await cache.addAll([...new Set([...scripts, ...styles, ...resources])]);
        if (
            page.component === 'Expenses' &&
            page.props.auth.user?.id === userId &&
            navigator.onLine
        )
            localStorage.setItem('xlite-offline-page', snapshot);
    } catch {
        /* Do not replace a working snapshot if preparation fails. */
    }
}
onMounted(() => {
    updatePending();
    window.addEventListener('xlite-offline-updated', updatePending);
    window.addEventListener('storage', updatePending);
    window.addEventListener('online', updateConnection);
    window.addEventListener('offline', updateConnection);
    window.addEventListener('xlite-connection-failed', markDisconnected);
    window.addEventListener('xlite-connection-restored', updateConnection);
    window.addEventListener('xlite-access-changed', accessChanged);
    void prepareOfflinePage();
});
onUnmounted(() => {
    window.removeEventListener('xlite-offline-updated', updatePending);
    window.removeEventListener('storage', updatePending);
    window.removeEventListener('online', updateConnection);
    window.removeEventListener('offline', updateConnection);
    window.removeEventListener('xlite-connection-failed', markDisconnected);
    window.removeEventListener('xlite-connection-restored', updateConnection);
    window.removeEventListener('xlite-access-changed', accessChanged);
});
const expenseOpen = ref(false);
const canCreateItem = computed(
    () =>
        !offline.value &&
        page.props.householdAllowedItemIds === null &&
        page.props.householdPermissions.includes('item_create'),
);
const editing = ref<number | null>(null);
const originalPayerName = ref('');
const heading = computed(() =>
    editing.value ? 'Edit expense' : 'Add an expense',
);
function resetExpense() {
    expenseOpen.value = false;
    editing.value = null;
    expense.reset();
    expense.clearErrors();
    if (needsRefresh && navigator.onLine) {
        needsRefresh = false;
        router.reload();
    }
}
function newExpense() {
    resetExpense();
    expense.household_id = props.household?.id ?? 0;
    expenseOpen.value = true;
}
function edit(item: Expense) {
    editing.value = item.id;
    originalPayerName.value = item.payer?.name ?? 'Not specified';
    expense.amount = minorToInput(
        item.amount,
        props.household?.currency ?? 'UGX',
        precision.value,
    );
    expense.expense_date = item.expense_date;
    expense.expense_item_id = item.expense_item_id
        ? String(item.expense_item_id)
        : '';
    expense.expense_item_name = '';
    expense.notes = item.notes ?? '';
    expense.clearErrors();
    expenseOpen.value = true;
}
function updateAmount(event: Event) {
    const input = event.target as HTMLInputElement;
    const typed = input.value;
    const cursor = input.selectionStart ?? typed.length;
    const currency = props.household?.currency ?? 'UGX';
    if (!isAmountInput(typed, precision.value)) {
        input.value = formatAmountInput(
            expense.amount,
            currency,
            precision.value,
        );
        const position = Math.min(Math.max(0, cursor - 1), input.value.length);
        input.setSelectionRange(position, position);
        return;
    }
    const raw = parseAmountInput(typed, currency, precision.value);
    expense.amount = raw;
    const formatted = formatAmountInput(raw, currency, precision.value);
    input.value = formatted;
    if (
        precision.value > 0
            ? /^[\d,]*(?:\.\d*)?$/.test(typed)
            : /^[\d,]*$/.test(typed)
    ) {
        const digitsBeforeCursor = typed
            .slice(0, cursor)
            .replace(/,/g, '').length;
        let position = 0;
        let digitsSeen = 0;
        while (position < formatted.length && digitsSeen < digitsBeforeCursor) {
            if (formatted[position] !== ',') digitsSeen++;
            position++;
        }
        input.setSelectionRange(position, position);
    }
}
function saveExpense() {
    if (offline.value) {
        if (editing.value || !props.household || !page.props.auth.user) return;
        const item = props.items.find(
            (item) => String(item.id) === expense.expense_item_id,
        );
        const match = /^(0|[1-9][0-9]*)(?:\.([0-9]+))?$/.exec(expense.amount);
        if (!item) {
            expense.setError(
                'expense_item_id',
                'Select an existing expense item.',
            );
            return;
        }
        if (
            !match ||
            (match[2] ?? '').length > precision.value ||
            !/[1-9]/.test(expense.amount) ||
            (match[1] + (match[2] ?? '').padEnd(precision.value, '0')).replace(
                /^0+/,
                '',
            ).length > 15
        ) {
            expense.setError(
                'amount',
                'Enter a valid positive amount for this currency.',
            );
            return;
        }
        try {
            const id = crypto.randomUUID();
            const entry: PendingExpense = {
                id,
                user_id: page.props.auth.user.id,
                household_id: props.household.id,
                household_name: props.household.name,
                expense_item_id: item.id,
                item_name: item.name,
                currency: props.household.currency,
                amount: expense.amount,
                expense_date: expense.expense_date,
                notes: expense.notes,
            };
            localStorage.setItem(
                `xlite-offline-entry:${id}`,
                JSON.stringify(entry),
            );
            updatePending();
            window.dispatchEvent(new Event('xlite-offline-updated'));
            resetExpense();
        } catch {
            expense.setError(
                'amount',
                'Could not save on this device. Check browser storage and try again.',
            );
        }
        return;
    }
    if (editing.value)
        expense.put(`/expenses/${editing.value}`, {
            onSuccess: resetExpense,
        });
    else
        expense.post('/expenses', {
            onSuccess: resetExpense,
        });
}
const trashTarget = ref<Expense | null>(null);
const trashForm = useForm({});
function closeTrash() {
    trashTarget.value = null;
    trashForm.clearErrors();
}
function moveToTrash() {
    if (trashTarget.value)
        trashForm.delete(`/expenses/${trashTarget.value.id}`, {
            preserveScroll: true,
            onSuccess: closeTrash,
        });
}
const selectedGroupKey = ref<string | null>(null);
const detailEntries = ref<Expense[] | null>(null);
const detailPage = ref(1);
const detailLastPage = ref(1);
const detailLoading = ref(false);
const detailError = ref('');
let detailRequest = 0;
const selectedGroup = computed(() => {
    const group = props.expenses.data.find(
        (entry) => entry.key === selectedGroupKey.value,
    );
    return group
        ? { ...group, entries: detailEntries.value ?? group.entries }
        : null;
});
async function loadDetails(number = 1) {
    const key = selectedGroupKey.value;
    if (!key || !props.household) return;
    const sequence = ++detailRequest;
    detailError.value = '';
    if (offline.value) {
        detailEntries.value = null;
        detailPage.value = 1;
        detailLastPage.value = 1;
        return;
    }
    detailLoading.value = true;
    const params = new URLSearchParams({
        key,
        household_id: String(props.household.id),
        page: String(number),
    });
    for (const [name, value] of Object.entries(props.filters))
        if (value) params.set(name, value);
    try {
        const response = await fetch(`/expenses/history?${params}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            cache: 'no-store',
        });
        if (
            !response.ok ||
            !response.headers.get('content-type')?.includes('application/json')
        )
            throw new Error();
        const result = await response.json();
        if (sequence !== detailRequest || key !== selectedGroupKey.value)
            return;
        detailEntries.value = result.entries;
        detailPage.value = result.current_page;
        detailLastPage.value = result.last_page;
    } catch {
        if (sequence === detailRequest)
            detailError.value =
                'Could not load this history. Check your connection and try again.';
    } finally {
        if (sequence === detailRequest) detailLoading.value = false;
    }
}
watch(selectedGroupKey, (key) => {
    detailRequest++;
    detailLoading.value = false;
    detailEntries.value = null;
    detailPage.value = 1;
    detailLastPage.value = 1;
    detailError.value = '';
    if (key) void loadDetails();
});
function editFromDetails(item: Expense) {
    selectedGroupKey.value = null;
    edit(item);
}
function trashFromDetails(item: Expense) {
    selectedGroupKey.value = null;
    trashTarget.value = item;
}
const dateFilterVersion = ref(0);
let filterTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => [
        filters.search,
        filters.period,
        filters.month,
        filters.from,
        filters.to,
    ],
    () => {
        clearTimeout(filterTimer);
        if (filters.period === 'month' && !filters.month) return;
        if (
            filters.period === 'custom' &&
            filters.from &&
            filters.to &&
            filters.from > filters.to
        )
            return;
        filterTimer = setTimeout(() => {
            filters.get('/expenses', {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 300);
    },
);
function clearFilters() {
    dateFilterVersion.value++;
    filters.search = '';
    filters.period = 'month';
    filters.month = localDate.slice(0, 7);
    filters.from = '';
    filters.to = '';
}
function coveredMonthLabel(month: string) {
    const [year, monthNumber] = month.slice(0, 7).split('-').map(Number);
    return new Intl.DateTimeFormat('en', {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(year, monthNumber - 1, 1)));
}
function money(amount: string) {
    const currency = props.household?.currency ?? 'UGX';
    return formatMoney(
        amount,
        currency,
        currencyDigits(currency, page.props.currencies),
    );
}
</script>

<template>
    <Head title="Expenses" />
    <main class="w-full space-y-7 px-4 py-8 sm:px-6 lg:px-8">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-sm font-semibold tracking-wide text-emerald-700 uppercase dark:text-emerald-400"
                >
                    {{ household?.name ?? 'Your household' }}
                </p>
                <h1 class="mt-2 text-3xl font-semibold tracking-tight">
                    Expenses
                </h1>
                <p class="mt-2 text-muted-foreground">
                    Keep a shared record of where your money goes.
                </p>
                <p v-if="offline" class="mt-2 text-sm text-amber-700">
                    Showing saved information. New expenses will sync when you
                    reconnect.
                </p>
            </div>
            <button
                type="button"
                v-if="
                    page.props.householdPermissions.includes('expense_create')
                "
                :disabled="!household"
                class="inline-flex items-center gap-2 rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 disabled:opacity-50"
                @click="newExpense"
            >
                <Plus class="size-4" aria-hidden="true" /> Add expense
            </button>
        </header>
        <div v-if="!household" class="rounded-xl border bg-card p-6">
            <p>Create a household before adding expenses.</p>
            <Link
                href="/household"
                class="mt-3 inline-block text-emerald-700 underline dark:text-emerald-400"
                >Set up household</Link
            >
        </div>
        <section
            v-if="pending.length"
            class="rounded-2xl border bg-card p-6"
            aria-labelledby="pending-heading"
        >
            <h2 id="pending-heading" class="text-xl font-semibold">
                Pending sync ({{ pending.length }})
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Saved on this device. These expenses are not yet included in the
                totals below.
            </p>
            <div class="mt-4 space-y-3 sm:hidden">
                <article
                    v-for="entry in pending"
                    :key="entry.id"
                    class="rounded-lg border p-4 text-sm"
                >
                    <div class="flex justify-between gap-3">
                        <span class="font-semibold">{{ entry.item_name }}</span
                        ><span class="font-semibold"
                            >{{ entry.currency }}
                            {{
                                formatAmountInput(
                                    entry.amount,
                                    entry.currency,
                                    precision,
                                )
                            }}</span
                        >
                    </div>
                    <p class="mt-1 text-muted-foreground">
                        {{ formatDate(entry.expense_date) }}
                    </p>
                    <p class="mt-2 font-medium text-amber-700">
                        {{ entry.error ? 'Needs attention' : 'Pending sync' }}
                    </p>
                    <p v-if="entry.error" class="mt-1 text-xs">
                        {{ entry.error }}
                    </p>
                    <Button
                        variant="outline"
                        size="sm"
                        class="mt-3"
                        @click="
                            pendingError = '';
                            pendingRemoval = entry;
                        "
                        >Remove pending entry</Button
                    >
                </article>
            </div>
            <div class="mt-4 hidden overflow-x-auto rounded-lg border sm:block">
                <table class="w-full min-w-[600px] text-left text-sm">
                    <thead class="bg-muted">
                        <tr>
                            <th class="px-4 py-3">Item</th>
                            <th class="px-4 py-3">Date</th>
                            <th class="px-4 py-3">Amount</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="entry in pending" :key="entry.id">
                            <td class="px-4 py-3">{{ entry.item_name }}</td>
                            <td class="px-4 py-3">
                                {{ formatDate(entry.expense_date) }}
                            </td>
                            <td class="px-4 py-3">
                                {{ entry.currency }}
                                {{
                                    formatAmountInput(
                                        entry.amount,
                                        entry.currency,
                                        precision,
                                    )
                                }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="font-medium text-amber-700">{{
                                    entry.error
                                        ? 'Needs attention'
                                        : 'Pending sync'
                                }}</span>
                                <p v-if="entry.error" class="mt-1 text-xs">
                                    {{ entry.error }}
                                </p>
                            </td>
                            <td class="px-4 py-3">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    @click="
                                        pendingError = '';
                                        pendingRemoval = entry;
                                    "
                                    >Remove</Button
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <Dialog
            :open="!!pendingRemoval"
            @update:open="
                (v) => {
                    if (!v) pendingRemoval = null;
                }
            "
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle>Remove pending expense?</DialogTitle
                    ><DialogDescription
                        >This removes the unsynced entry from this device. To
                        correct it, remove it and record the expense again. Any
                        expense already synced to the household is not
                        deleted.</DialogDescription
                    ></DialogHeader
                >
                <p v-if="pendingError" class="text-sm text-destructive">
                    {{ pendingError }}
                </p>
                <div class="flex justify-end gap-2">
                    <Button variant="outline" @click="pendingRemoval = null"
                        >Cancel</Button
                    ><Button variant="destructive" @click="removePending"
                        >Remove pending entry</Button
                    >
                </div></DialogContent
            ></Dialog
        >
        <div class="space-y-6">
            <section
                aria-labelledby="history-heading"
                class="rounded-2xl border bg-card p-6"
            >
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h2 id="history-heading" class="text-xl font-semibold">
                            Expense history
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Active expenses matching the filters below.
                        </p>
                    </div>
                    <div class="text-right">
                        <p class="text-sm text-muted-foreground">
                            Filtered total
                        </p>
                        <p class="text-xl font-semibold">{{ money(total) }}</p>
                    </div>
                </div>
                <div class="mt-5 space-y-4">
                    <fieldset
                        :disabled="offline"
                        class="grid gap-3 disabled:opacity-60 sm:grid-cols-2 xl:grid-cols-4"
                    >
                        <div>
                            <label for="search" class="text-sm font-medium"
                                >Item name</label
                            ><input
                                id="search"
                                v-model="filters.search"
                                maxlength="100"
                                class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                                placeholder="Search items"
                            />
                        </div>
                        <div>
                            <label for="period" class="text-sm font-medium"
                                >Payment period</label
                            ><select
                                id="period"
                                v-model="filters.period"
                                class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                            >
                                <option value="month">Selected month</option>
                                <option value="all">All months</option>
                                <option value="today">Today</option>
                                <option value="yesterday">Yesterday</option>
                                <option value="custom">Custom dates</option>
                            </select>
                        </div>
                        <div v-if="filters.period === 'month'">
                            <label for="month" class="text-sm font-medium"
                                >Payment month</label
                            ><input
                                id="month"
                                v-model="filters.month"
                                type="month"
                                class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                            />
                        </div>
                        <template v-if="filters.period === 'custom'">
                            <div>
                                <label for="from" class="text-sm font-medium"
                                    >From</label
                                ><DateInput
                                    id="from"
                                    :key="`from-${dateFilterVersion}`"
                                    v-model="filters.from"
                                    class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                                />
                            </div>
                            <div>
                                <label for="to" class="text-sm font-medium"
                                    >To</label
                                ><DateInput
                                    id="to"
                                    :key="`to-${dateFilterVersion}`"
                                    v-model="filters.to"
                                    class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                                />
                                <p
                                    v-if="
                                        filters.from &&
                                        filters.to &&
                                        filters.from > filters.to
                                    "
                                    class="mt-1 text-sm text-destructive"
                                >
                                    End date must be on or after the start date.
                                </p>
                                <InputError :message="filters.errors.to" />
                            </div>
                        </template>
                        <div class="flex items-end">
                            <Button
                                type="button"
                                variant="outline"
                                @click="clearFilters"
                                >Reset</Button
                            >
                        </div>
                    </fieldset>
                </div>
                <p
                    v-if="!expenses.data.length"
                    class="mt-6 rounded-lg bg-muted p-5 text-sm text-muted-foreground"
                >
                    No expenses match this view yet.
                </p>
                <div
                    v-if="expenses.data.length"
                    class="mt-5 space-y-3 sm:hidden"
                >
                    <article
                        v-for="group in expenses.data"
                        :key="group.key"
                        class="rounded-lg border p-4"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h3 class="font-semibold">
                                    {{ group.item_name }}
                                </h3>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{
                                        group.payment_count ??
                                        group.entries.length
                                    }}
                                    payments · Last paid
                                    {{
                                        formatDate(
                                            group.entries[0]?.expense_date,
                                        )
                                    }}
                                </p>
                            </div>
                            <span class="font-semibold whitespace-nowrap">{{
                                money(group.amount)
                            }}</span>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            class="mt-3 min-h-11 w-full"
                            :aria-label="`View ${group.item_name} details`"
                            @click="selectedGroupKey = group.key"
                            >View details</Button
                        >
                    </article>
                </div>
                <div
                    v-if="expenses.data.length"
                    class="mt-5 hidden overflow-x-auto rounded-lg border sm:block"
                    role="region"
                    aria-label="Expense history table"
                    tabindex="0"
                >
                    <table class="w-full min-w-[640px] text-left text-sm">
                        <caption class="sr-only">
                            Expenses matching the selected filters
                        </caption>
                        <thead class="bg-muted text-muted-foreground">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-medium">
                                    Item
                                </th>
                                <th scope="col" class="px-4 py-3 font-medium">
                                    Payments
                                </th>
                                <th scope="col" class="px-4 py-3 font-medium">
                                    Last payment
                                </th>
                                <th
                                    scope="col"
                                    class="px-4 py-3 text-right font-medium"
                                >
                                    Total
                                </th>
                                <th
                                    scope="col"
                                    class="px-4 py-3 text-right font-medium"
                                >
                                    Action
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="group in expenses.data" :key="group.key">
                                <th scope="row" class="px-4 py-3 font-medium">
                                    {{ group.item_name }}
                                </th>
                                <td class="px-4 py-3 text-muted-foreground">
                                    {{
                                        group.payment_count ??
                                        group.entries.length
                                    }}
                                </td>
                                <td
                                    class="px-4 py-3 whitespace-nowrap text-muted-foreground"
                                >
                                    {{
                                        formatDate(
                                            group.entries[0]?.expense_date,
                                        )
                                    }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right font-semibold whitespace-nowrap"
                                >
                                    {{ money(group.amount) }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        :aria-label="`View ${group.item_name} details`"
                                        @click="selectedGroupKey = group.key"
                                        >View</Button
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <nav
                    v-if="expenses.links.length > 3"
                    aria-label="Expense pages"
                    class="mt-4 flex flex-wrap gap-2"
                >
                    <template v-for="link in expenses.links" :key="link.label"
                        ><Link
                            v-if="link.url"
                            :href="link.url"
                            :aria-current="link.active ? 'page' : undefined"
                            class="rounded border px-3 py-1 text-sm"
                            v-html="link.label" /><span
                            v-else
                            class="px-3 py-1 text-sm text-muted-foreground"
                            v-html="link.label"
                    /></template>
                </nav>
            </section>
        </div>
        <Dialog
            :open="selectedGroup !== null"
            @update:open="
                (open) => {
                    if (!open) selectedGroupKey = null;
                }
            "
        >
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle
                        >{{ selectedGroup?.item_name }} details</DialogTitle
                    >
                    <DialogDescription
                        >Individual expenses for the selected
                        period.</DialogDescription
                    >
                </DialogHeader>
                <template v-if="selectedGroup">
                    <div
                        class="flex items-center justify-between rounded-lg bg-muted px-4 py-3"
                    >
                        <span class="text-sm text-muted-foreground"
                            >Total for this period</span
                        >
                        <span class="font-semibold">{{
                            money(selectedGroup.amount)
                        }}</span>
                    </div>
                    <p
                        v-if="
                            offline && (selectedGroup.payment_count ?? 0) > 20
                        "
                        class="text-sm text-muted-foreground"
                    >
                        Offline: showing the 20 most recent payments saved on
                        this device. Connect to see the full history.
                    </p>
                    <p
                        v-if="detailLoading"
                        class="text-sm text-muted-foreground"
                        role="status"
                    >
                        Loading history…
                    </p>
                    <div
                        v-if="detailError"
                        class="flex flex-wrap items-center gap-2 text-sm text-destructive"
                        role="alert"
                    >
                        {{ detailError }}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            @click="loadDetails(detailPage)"
                            >Retry</Button
                        >
                    </div>
                    <nav
                        v-if="!offline && detailLastPage > 1"
                        aria-label="Payment history pages"
                        class="flex items-center justify-between gap-3"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="detailPage <= 1 || detailLoading"
                            @click="loadDetails(detailPage - 1)"
                            >Previous</Button
                        >
                        <span class="text-sm"
                            >Page {{ detailPage }} of {{ detailLastPage }}</span
                        >
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            :disabled="
                                detailPage >= detailLastPage || detailLoading
                            "
                            @click="loadDetails(detailPage + 1)"
                            >Next</Button
                        >
                    </nav>
                    <div class="space-y-3 sm:hidden">
                        <article
                            v-for="item in selectedGroup.entries"
                            :key="item.row_key ?? item.id"
                            class="rounded-lg border p-4 text-sm"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="font-medium">
                                        {{ formatDate(item.expense_date) }}
                                    </p>
                                    <p
                                        class="mt-1 text-muted-foreground capitalize"
                                    >
                                        {{
                                            item.expense_type === 'unspecified'
                                                ? 'Not specified'
                                                : item.expense_type
                                        }}<span
                                            v-if="
                                                item.expense_type ===
                                                    'monthly' &&
                                                item.covered_month
                                            "
                                        >
                                            · Month covered:
                                            {{
                                                coveredMonthLabel(
                                                    item.covered_month,
                                                )
                                            }}</span
                                        ><span
                                            v-else-if="
                                                item.expense_type ===
                                                    'monthly' &&
                                                item.bill_allocations?.length
                                            "
                                        >
                                            ·
                                            {{
                                                item.bill_allocations
                                                    .map((a) =>
                                                        a.month.slice(0, 7),
                                                    )
                                                    .join(', ')
                                            }}</span
                                        >
                                    </p>
                                    <p class="mt-1 text-muted-foreground">
                                        Paid by
                                        {{
                                            item.payer?.name ?? 'Not specified'
                                        }}
                                    </p>
                                </div>
                                <span class="font-semibold">{{
                                    money(item.amount)
                                }}</span>
                            </div>
                            <p
                                v-if="item.notes"
                                class="mt-2 break-words whitespace-pre-wrap text-muted-foreground"
                            >
                                {{ item.notes }}
                            </p>
                            <div class="mt-3 flex gap-2">
                                <Button
                                    v-if="
                                        !offline &&
                                        item.expense_type !== 'monthly' &&
                                        page.props.householdPermissions.includes(
                                            'expense_edit',
                                        )
                                    "
                                    type="button"
                                    variant="outline"
                                    class="min-h-11"
                                    @click="editFromDetails(item)"
                                    ><Pencil aria-hidden="true" /> Edit</Button
                                ><Button
                                    v-if="
                                        !offline &&
                                        page.props.householdPermissions.includes(
                                            'expense_trash',
                                        )
                                    "
                                    type="button"
                                    variant="outline"
                                    class="min-h-11 text-destructive"
                                    @click="trashFromDetails(item)"
                                    ><Trash2 aria-hidden="true" /> Trash</Button
                                >
                            </div>
                        </article>
                    </div>
                    <div
                        class="hidden overflow-x-auto rounded-lg border sm:block"
                    >
                        <table class="w-full min-w-[540px] text-left text-sm">
                            <caption class="sr-only">
                                Entries for
                                {{ selectedGroup.item_name }}
                            </caption>
                            <thead class="bg-muted text-muted-foreground">
                                <tr>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 font-medium"
                                    >
                                        Date
                                    </th>
                                    <th
                                        v-if="
                                            selectedGroup.entries.some(
                                                (entry) =>
                                                    entry.expense_type ===
                                                    'monthly',
                                            )
                                        "
                                        scope="col"
                                        class="px-4 py-3 font-medium"
                                    >
                                        Month covered
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 font-medium"
                                    >
                                        Paid by
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-right font-medium"
                                    >
                                        Amount
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-4 py-3 text-right font-medium"
                                    >
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr
                                    v-for="item in selectedGroup.entries"
                                    :key="item.row_key ?? item.id"
                                >
                                    <td class="px-4 py-3">
                                        <span class="whitespace-nowrap">{{
                                            formatDate(item.expense_date)
                                        }}</span>
                                        <p
                                            class="mt-1 text-xs text-muted-foreground capitalize"
                                        >
                                            {{
                                                item.expense_type ===
                                                'unspecified'
                                                    ? 'Not specified'
                                                    : item.expense_type
                                            }}
                                        </p>
                                        <p
                                            v-if="item.notes"
                                            class="mt-1 max-w-xs text-xs break-words whitespace-pre-wrap text-muted-foreground"
                                        >
                                            {{ item.notes }}
                                        </p>
                                    </td>
                                    <td
                                        v-if="
                                            selectedGroup.entries.some(
                                                (entry) =>
                                                    entry.expense_type ===
                                                    'monthly',
                                            )
                                        "
                                        class="px-4 py-3 whitespace-nowrap"
                                    >
                                        {{
                                            item.expense_type === 'monthly' &&
                                            item.covered_month
                                                ? coveredMonthLabel(
                                                      item.covered_month,
                                                  )
                                                : item.expense_type ===
                                                    'monthly'
                                                  ? item.bill_allocations
                                                        ?.map((a) =>
                                                            a.month.slice(0, 7),
                                                        )
                                                        .join(', ') || '—'
                                                  : '—'
                                        }}
                                    </td>
                                    <td class="px-4 py-3">
                                        {{
                                            item.payer?.name ?? 'Not specified'
                                        }}
                                    </td>
                                    <td
                                        class="px-4 py-3 text-right whitespace-nowrap"
                                    >
                                        {{ money(item.amount) }}
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex justify-end gap-2">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon-sm"
                                                :aria-label="`Edit ${selectedGroup.item_name} expense from ${formatDate(item.expense_date)}`"
                                                v-if="
                                                    !offline &&
                                                    item.expense_type !==
                                                        'monthly' &&
                                                    page.props.householdPermissions.includes(
                                                        'expense_edit',
                                                    )
                                                "
                                                title="Edit expense"
                                                @click="editFromDetails(item)"
                                                ><Pencil aria-hidden="true"
                                            /></Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="icon-sm"
                                                class="text-destructive hover:text-destructive"
                                                :aria-label="`Move ${selectedGroup.item_name} expense from ${formatDate(item.expense_date)} to Trash`"
                                                v-if="
                                                    !offline &&
                                                    page.props.householdPermissions.includes(
                                                        'expense_trash',
                                                    )
                                                "
                                                title="Move to Trash"
                                                @click="trashFromDetails(item)"
                                                ><Trash2 aria-hidden="true"
                                            /></Button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </DialogContent>
        </Dialog>
        <Dialog
            v-model:open="expenseOpen"
            @update:open="
                (open) => {
                    if (!open) resetExpense();
                }
            "
            ><DialogContent
                class="top-auto bottom-0 max-h-[90dvh] translate-y-0 overflow-y-auto rounded-b-none pb-[max(1.5rem,env(safe-area-inset-bottom))] sm:top-1/2 sm:bottom-auto sm:-translate-y-1/2 sm:rounded-lg"
                ><DialogHeader
                    ><DialogTitle>{{ heading }}</DialogTitle
                    ><DialogDescription
                        >{{
                            precision > 0
                                ? `Amounts support up to ${precision} decimal places.`
                                : 'Amounts use whole currency units.'
                        }}
                        Fields marked * are required.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="saveExpense">
                    <div>
                        <label
                            for="expense-item-name"
                            class="text-sm font-medium"
                            >Expense item name *</label
                        >
                        <ItemNameSelect
                            v-model="expense.expense_item_id"
                            v-model:new-item-name="expense.expense_item_name"
                            :items="items"
                            :can-create="canCreateItem"
                        />
                        <div class="mt-2">
                            <p
                                id="item-name-help"
                                class="text-xs text-muted-foreground"
                            >
                                {{
                                    expense.expense_item_name
                                        ? canCreateItem
                                            ? 'This new item will be added when you save the expense.'
                                            : 'You do not have permission to add new items. Select an existing item.'
                                        : canCreateItem
                                          ? 'Select an existing item or type a new name.'
                                          : 'Search for and select an existing item.'
                                }}
                            </p>
                        </div>
                        <InputError :message="expense.errors.household_id" />
                        <InputError
                            :message="
                                expense.errors.expense_item_name ??
                                expense.errors.expense_item_id
                            "
                        />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="amount" class="text-sm font-medium">{{
                                `Amount (${household?.currency ?? 'UGX'}) *`
                            }}</label
                            ><input
                                id="amount"
                                :value="
                                    formatAmountInput(
                                        expense.amount,
                                        household?.currency ?? 'UGX',
                                        precision,
                                    )
                                "
                                :inputmode="
                                    precision > 0 ? 'decimal' : 'numeric'
                                "
                                aria-describedby="amount-help"
                                @input="updateAmount"
                                required
                                class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                                :placeholder="
                                    precision > 0 ? 'e.g. 25.50' : 'e.g. 25,000'
                                "
                            />
                            <p
                                id="amount-help"
                                class="mt-1 text-xs text-muted-foreground"
                            >
                                {{
                                    precision > 0
                                        ? `Enter a positive amount with up to ${precision} decimal places.`
                                        : 'Enter numbers only; commas are added automatically.'
                                }}
                            </p>
                            <InputError :message="expense.errors.amount" />
                        </div>
                        <div>
                            <label for="date" class="text-sm font-medium"
                                >Date *</label
                            ><DateInput
                                id="date"
                                v-model="expense.expense_date"
                                required
                                class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                            /><InputError
                                :message="expense.errors.expense_date"
                            />
                        </div>
                    </div>
                    <div>
                        <p class="text-sm font-medium">Paid by</p>
                        <p
                            class="mt-1 rounded-md border bg-muted/40 px-3 py-2 text-sm"
                        >
                            {{
                                editing
                                    ? originalPayerName
                                    : page.props.auth.user?.name
                            }}
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{
                                editing
                                    ? 'The original payer is kept when editing.'
                                    : 'Your account is recorded as the person entering this expense.'
                            }}
                        </p>
                    </div>
                    <div>
                        <label for="notes" class="text-sm font-medium"
                            >Notes</label
                        ><textarea
                            id="notes"
                            v-model="expense.notes"
                            maxlength="5000"
                            rows="2"
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        /><InputError :message="expense.errors.notes" />
                    </div>
                    <div class="flex justify-end gap-3">
                        <button
                            type="button"
                            class="rounded-md border px-4 py-2 text-sm"
                            @click="resetExpense"
                        >
                            Cancel</button
                        ><button
                            type="submit"
                            :disabled="
                                expense.processing ||
                                (!expense.expense_item_id &&
                                    (!expense.expense_item_name.trim() ||
                                        !canCreateItem))
                            "
                            class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                        >
                            {{ editing ? 'Save changes' : 'Add expense' }}
                        </button>
                    </div>
                </form>
            </DialogContent></Dialog
        >
        <Dialog
            :open="trashTarget !== null"
            @update:open="
                (open) => {
                    if (!open) closeTrash();
                }
            "
        >
            <DialogContent>
                <DialogHeader
                    ><DialogTitle>Move expense to Trash?</DialogTitle
                    ><DialogDescription
                        v-if="
                            trashTarget?.expense_type === 'monthly' &&
                            (trashTarget.covered_month_count ?? 0) > 0
                        "
                    >
                        This moves the entire
                        {{ trashTarget.item_name }} payment of
                        {{
                            money(
                                trashTarget.payment_amount ??
                                    trashTarget.amount,
                            )
                        }}
                        to Trash, including all
                        {{ trashTarget.covered_month_count }} covered
                        {{
                            trashTarget.covered_month_count === 1
                                ? 'month'
                                : 'months'
                        }}. Their bill balances will be recalculated. Household
                        members can restore the payment from Trash.
                    </DialogDescription>
                    <DialogDescription v-else
                        >{{ trashTarget?.item_name }} will be removed from
                        spending totals. Household members can restore it from
                        Trash.</DialogDescription
                    ></DialogHeader
                >
                <div class="flex justify-end gap-3">
                    <Button type="button" variant="outline" @click="closeTrash"
                        >Cancel</Button
                    ><Button
                        type="button"
                        variant="destructive"
                        :disabled="trashForm.processing"
                        @click="moveToTrash"
                        >Move to Trash</Button
                    >
                </div>
            </DialogContent>
        </Dialog>
    </main>
</template>
