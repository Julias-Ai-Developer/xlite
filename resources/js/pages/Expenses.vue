<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Pencil, Plus, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import InputError from '@/components/InputError.vue';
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
    amount: '',
    expense_date: localDate,
    expense_item_id: '',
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
const expenseOpen = ref(false);
const itemOpen = ref(false);
const itemForm = useForm({ name: '', return_to: 'expenses' });
function closeItem() {
    itemOpen.value = false;
    itemForm.reset('name');
    itemForm.clearErrors();
}
function saveItem() {
    itemForm.post('/items', {
        preserveScroll: true,
        onSuccess: (response) => {
            const id = response.props.createdExpenseItemId;
            if (typeof id === 'number') {
                expense.expense_item_id = String(id);
                expense.clearErrors('expense_item_id');
            }
            closeItem();
        },
    });
}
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
}
function newExpense() {
    resetExpense();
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
const selectedGroup = computed(
    () =>
        props.expenses.data.find(
            (group) => group.key === selectedGroupKey.value,
        ) ?? null,
);
function editFromDetails(item: Expense) {
    selectedGroupKey.value = null;
    edit(item);
}
function trashFromDetails(item: Expense) {
    selectedGroupKey.value = null;
    trashTarget.value = item;
}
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
    filters.search = '';
    filters.period = 'month';
    filters.month = localDate.slice(0, 7);
    filters.from = '';
    filters.to = '';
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
    <main class="mx-auto w-full max-w-6xl space-y-7 px-4 py-8 sm:px-6 lg:px-8">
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
                <a
                    href="/offline.html"
                    class="mt-2 inline-block text-sm text-emerald-700 underline"
                    >Offline expenses and pending sync</a
                >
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
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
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
                                >Period</label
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
                                >Month</label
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
                                ><input
                                    id="from"
                                    v-model="filters.from"
                                    type="date"
                                    class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                                />
                            </div>
                            <div>
                                <label for="to" class="text-sm font-medium"
                                    >To</label
                                ><input
                                    id="to"
                                    v-model="filters.to"
                                    type="date"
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
                    </div>
                </div>
                <p
                    v-if="!expenses.data.length"
                    class="mt-6 rounded-lg bg-muted p-5 text-sm text-muted-foreground"
                >
                    No expenses match this view yet.
                </p>
                <div
                    v-else
                    class="mt-5 overflow-x-auto rounded-lg border"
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
                                    Entries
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
                                    {{ group.entries.length }}
                                </td>
                                <td
                                    class="px-4 py-3 whitespace-nowrap text-muted-foreground"
                                >
                                    {{ group.entries[0]?.expense_date ?? '—' }}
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
                <p class="mt-5 text-sm text-muted-foreground">
                    Looking for a removed expense?
                    <Link
                        href="/trash"
                        class="text-emerald-700 underline dark:text-emerald-400"
                        >Open Trash</Link
                    >
                </p>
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
                    <div class="overflow-x-auto rounded-lg border">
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
                                    :key="item.id"
                                >
                                    <td class="px-4 py-3">
                                        <span class="whitespace-nowrap">{{
                                            item.expense_date
                                        }}</span>
                                        <p
                                            v-if="item.notes"
                                            class="mt-1 max-w-xs text-xs break-words whitespace-pre-wrap text-muted-foreground"
                                        >
                                            {{ item.notes }}
                                        </p>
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
                                                :aria-label="`Edit ${selectedGroup.item_name} expense from ${item.expense_date}`"
                                                v-if="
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
                                                :aria-label="`Move ${selectedGroup.item_name} expense from ${item.expense_date} to Trash`"
                                                v-if="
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
            ><DialogContent class="max-h-[90vh] overflow-y-auto"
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
                        <label for="description" class="text-sm font-medium"
                            >Expense item name *</label
                        >
                        <ItemNameSelect
                            v-model="expense.expense_item_id"
                            :items="items"
                        />
                        <div
                            class="mt-2 flex flex-wrap items-center justify-between gap-2"
                        >
                            <p
                                id="item-name-help"
                                class="text-xs text-muted-foreground"
                            >
                                Search and select an item.
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                v-if="
                                    page.props.householdPermissions.includes(
                                        'item_create',
                                    )
                                "
                                @click="itemOpen = true"
                                ><Plus aria-hidden="true" /> Add item</Button
                            >
                        </div>
                        <InputError :message="expense.errors.expense_item_id" />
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
                            ><input
                                id="date"
                                v-model="expense.expense_date"
                                type="date"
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
                            :disabled="expense.processing"
                            class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                        >
                            {{ editing ? 'Save changes' : 'Add expense' }}
                        </button>
                    </div>
                </form>
                <Dialog
                    :open="itemOpen"
                    @update:open="
                        (open) => {
                            if (!open) closeItem();
                        }
                    "
                >
                    <DialogContent>
                        <DialogHeader
                            ><DialogTitle>Add expense item</DialogTitle
                            ><DialogDescription
                                >Add an item for this household. It will be
                                selected in your expense.</DialogDescription
                            ></DialogHeader
                        >
                        <form class="space-y-4" @submit.prevent="saveItem">
                            <div>
                                <label
                                    for="new-expense-item"
                                    class="text-sm font-medium"
                                    >Item name *</label
                                ><input
                                    id="new-expense-item"
                                    v-model="itemForm.name"
                                    required
                                    maxlength="255"
                                    placeholder="e.g. Electricity"
                                    class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                                /><InputError :message="itemForm.errors.name" />
                            </div>
                            <div class="flex justify-end gap-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    @click="closeItem"
                                    >Cancel</Button
                                ><Button
                                    type="submit"
                                    :disabled="itemForm.processing"
                                    >Add item</Button
                                >
                            </div>
                        </form>
                    </DialogContent>
                </Dialog>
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
