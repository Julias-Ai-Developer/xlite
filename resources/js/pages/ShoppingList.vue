<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import DateInput from '@/components/DateInput.vue';
import { formatDate } from '@/lib/date';
import { Button } from '@/components/ui/button';
import InputError from '@/components/InputError.vue';
import ItemNameSelect from '@/components/ItemNameSelect.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    currencyDigits,
    formatMoney,
    minorToInput,
    parseAmountInput,
    formatAmountInput,
    isAmountInput,
} from '@/lib/money';
type Row = {
    id: number;
    expense_item_id: number;
    item: { name: string };
    expected_amount: string;
    bought_at: string | null;
    expense: {
        amount: string;
        expense_date: string;
        deleted_at: string | null;
    } | null;
};
const props = defineProps<{
    household: { id: number; name: string; currency: string };
    items: { id: number; name: string }[];
    shopping: Row[];
    shoppingSummaries: {
        id: number;
        active_count: number;
        bought_count: number;
    }[];
    shoppingPages: {
        current_page: number;
        last_page: number;
        links: { url: string | null; label: string; active: boolean }[];
    };
}>();
const page = usePage();
const digits = currencyDigits(props.household.currency, page.props.currencies);
const money = (v: string) => formatMoney(v, props.household.currency, digits);
const input = (v: string) =>
    formatAmountInput(
        minorToInput(v, props.household.currency, digits),
        props.household.currency,
        digits,
    );
function updateAmount(
    event: Event,
    current: string,
    set: (value: string) => void,
) {
    const target = event.target as HTMLInputElement;
    if (!isAmountInput(target.value, digits)) {
        target.value = current;
        return;
    }
    const formatted = formatAmountInput(
        parseAmountInput(target.value, props.household.currency, digits),
        props.household.currency,
        digits,
    );
    set(formatted);
    target.value = formatted;
}
const editing = ref<Row | null>(null),
    open = ref(false),
    buying = ref<Row | null>(null),
    deleting = ref<Row | null>(null);
const selectedItemId = ref<number | null>(null);
const groups = computed(() => {
    const result = new Map<
        number,
        {
            id: number;
            name: string;
            entries: Row[];
            active_count: number;
            bought_count: number;
        }
    >();
    for (const row of props.shopping) {
        if (!result.has(row.expense_item_id))
            result.set(row.expense_item_id, {
                id: row.expense_item_id,
                name: row.item.name,
                entries: [],
                active_count:
                    props.shoppingSummaries.find(
                        (summary) => summary.id === row.expense_item_id,
                    )?.active_count ?? 0,
                bought_count:
                    props.shoppingSummaries.find(
                        (summary) => summary.id === row.expense_item_id,
                    )?.bought_count ?? 0,
            });
        result.get(row.expense_item_id)!.entries.push(row);
    }
    return [...result.values()].sort(
        (a, b) =>
            Number(b.active_count > 0) - Number(a.active_count > 0) ||
            a.name.localeCompare(b.name),
    );
});
const existingActive = computed(
    () =>
        groups.value.find(
            (group) =>
                String(group.id) === form.expense_item_id &&
                group.active_count > 0,
        ) ?? null,
);
const detailEntries = ref<Row[] | null>(null);
const detailPage = ref(1);
const detailLastPage = ref(1);
const detailLoading = ref(false);
const detailError = ref('');
let detailRequest = 0;
const selectedGroup = computed(() => {
    const group = groups.value.find(
        (entry) => entry.id === selectedItemId.value,
    );
    return group
        ? { ...group, entries: detailEntries.value ?? group.entries }
        : null;
});
async function loadDetails(number = 1) {
    const id = selectedItemId.value;
    if (!id) return;
    const sequence = ++detailRequest;
    detailLoading.value = true;
    detailError.value = '';
    try {
        const params = new URLSearchParams({
            page: String(number),
            household_id: String(props.household.id),
        });
        const response = await fetch(
            `/shopping/items/${id}/history?${params}`,
            {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
            },
        );
        if (
            !response.ok ||
            !response.headers.get('content-type')?.includes('application/json')
        )
            throw new Error();
        const result = await response.json();
        if (sequence !== detailRequest || id !== selectedItemId.value) return;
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
watch(selectedItemId, (id) => {
    detailRequest++;
    detailLoading.value = false;
    detailEntries.value = null;
    detailPage.value = 1;
    detailLastPage.value = 1;
    detailError.value = '';
    if (id) void loadDetails();
});
function addAgain(id: number) {
    selectedItemId.value = null;
    edit();
    form.expense_item_id = String(id);
}
function fromDetails(action: 'edit' | 'buy' | 'remove', row: Row) {
    selectedItemId.value = null;
    if (action === 'edit') edit(row);
    else if (action === 'buy') buy(row);
    else deleting.value = row;
}
const form = useForm({
    household_id: props.household.id,
    expense_item_id: '',
    expense_item_name: '',
    expected_amount: '',
});
const now = new Date();
const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
const purchase = useForm({ amount: '', expense_date: today, notes: '' });
const remove = useForm({});
function edit(row?: Row) {
    editing.value = row ?? null;
    form.household_id = props.household.id;
    form.clearErrors();
    form.expense_item_id = row ? String(row.expense_item_id) : '';
    form.expense_item_name = '';
    form.expected_amount = row ? input(row.expected_amount) : '';
    open.value = true;
}
function save() {
    form.transform((d) => ({
        ...d,
        expected_amount: parseAmountInput(
            d.expected_amount,
            props.household.currency,
            digits,
        ),
    }));
    if (editing.value)
        form.put(`/shopping/${editing.value.id}`, {
            onSuccess: () => (open.value = false),
        });
    else form.post('/shopping', { onSuccess: () => (open.value = false) });
}
function buy(row: Row) {
    buying.value = row;
    purchase.clearErrors();
    purchase.amount = input(row.expected_amount);
    purchase.expense_date = today;
    purchase.notes = '';
}
function savePurchase() {
    if (!buying.value) return;
    purchase.transform((d) => ({
        ...d,
        amount: parseAmountInput(d.amount, props.household.currency, digits),
    }));
    purchase.post(`/shopping/${buying.value.id}/buy`, {
        onSuccess: () => (buying.value = null),
    });
}
</script>
<template>
    <Head title="Shopping list" />
    <main class="w-full space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-semibold text-emerald-700">
                    {{ household.name }}
                </p>
                <h1 class="mt-2 text-3xl font-semibold">Shopping list</h1>
                <p class="mt-2 text-muted-foreground">
                    Plan purchases and record the actual amount when bought.
                </p>
            </div>
            <Button
                v-if="
                    page.props.householdPermissions.includes('shopping_manage')
                "
                @click="edit()"
                >Add to list</Button
            >
        </header>
        <div
            v-if="!shopping.length"
            class="rounded-xl border bg-card p-8 text-center text-muted-foreground"
        >
            Your shopping list is empty.
        </div>
        <div v-else class="space-y-3">
            <article
                v-for="group in groups"
                :key="group.id"
                class="flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-card p-5"
            >
                <div>
                    <h2 class="font-semibold">{{ group.name }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{
                            group.active_count > 0
                                ? 'To buy'
                                : 'No active purchase'
                        }}
                        ·
                        {{ group.bought_count }}
                        bought
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button variant="outline" @click="selectedItemId = group.id"
                        >View</Button
                    ><Button
                        v-if="
                            group.active_count === 0 &&
                            page.props.householdPermissions.includes(
                                'shopping_manage',
                            )
                        "
                        @click="addAgain(group.id)"
                        >Add again</Button
                    >
                </div>
            </article>
        </div>
        <nav
            v-if="shoppingPages.last_page > 1"
            aria-label="Shopping pages"
            class="flex flex-wrap gap-2"
        >
            <template v-for="link in shoppingPages.links" :key="link.label">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    :aria-current="link.active ? 'page' : undefined"
                    class="rounded-md border px-3 py-2 text-sm"
                    :class="{ 'bg-emerald-700 text-white': link.active }"
                    v-html="link.label"
                />
                <span
                    v-else
                    class="rounded-md border px-3 py-2 text-sm text-muted-foreground"
                    v-html="link.label"
                />
            </template>
        </nav>
        <Dialog
            :open="!!selectedGroup"
            @update:open="
                (v) => {
                    if (!v) selectedItemId = null;
                }
            "
        >
            <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-2xl"
                ><DialogHeader
                    ><DialogTitle>{{ selectedGroup?.name }} details</DialogTitle
                    ><DialogDescription
                        >Planned purchases and purchase
                        history.</DialogDescription
                    ></DialogHeader
                >
                <template v-if="selectedGroup"
                    ><p
                        v-if="selectedGroup.active_count > 1"
                        class="rounded-md bg-amber-50 p-3 text-sm text-amber-900"
                    >
                        This item has older duplicate planned entries. Review
                        them below before adding another.
                    </p>
                    <p
                        v-if="detailLoading"
                        role="status"
                        class="text-sm text-muted-foreground"
                    >
                        Loading history…
                    </p>
                    <div
                        v-if="detailError"
                        role="alert"
                        class="flex items-center gap-2 text-sm text-destructive"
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
                        v-if="detailLastPage > 1"
                        aria-label="Shopping history pages"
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
                    <article
                        v-for="row in selectedGroup.entries"
                        :key="row.id"
                        class="space-y-2 rounded-lg border p-4 text-sm"
                    >
                        <div class="flex justify-between gap-3">
                            <span class="font-medium">{{
                                row.bought_at ? 'Bought' : 'To buy'
                            }}</span
                            ><span
                                >Expected {{ money(row.expected_amount) }}</span
                            >
                        </div>
                        <p
                            v-if="row.bought_at && row.expense"
                            class="text-muted-foreground"
                        >
                            Paid {{ money(row.expense.amount) }} ·
                            {{ formatDate(row.expense.expense_date)
                            }}<span v-if="row.expense.deleted_at">
                                · Expense in Trash</span
                            >
                        </p>
                        <p
                            v-else-if="row.bought_at"
                            class="text-muted-foreground"
                        >
                            Purchase expense no longer available.
                        </p>
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="
                                    !row.bought_at &&
                                    page.props.householdPermissions.includes(
                                        'shopping_manage',
                                    )
                                "
                                variant="outline"
                                size="sm"
                                @click="fromDetails('edit', row)"
                                >Edit</Button
                            ><Button
                                v-if="
                                    !row.bought_at &&
                                    page.props.householdPermissions.includes(
                                        'shopping_buy',
                                    ) &&
                                    page.props.householdPermissions.includes(
                                        'expense_create',
                                    )
                                "
                                size="sm"
                                @click="fromDetails('buy', row)"
                                >Mark as bought</Button
                            ><Button
                                v-if="
                                    page.props.householdPermissions.includes(
                                        'shopping_manage',
                                    )
                                "
                                variant="outline"
                                size="sm"
                                @click="fromDetails('remove', row)"
                                >Remove</Button
                            >
                        </div>
                    </article>
                </template>
            </DialogContent>
        </Dialog>
        <Dialog v-model:open="open"
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle>{{
                        editing ? 'Edit shopping item' : 'Add shopping item'
                    }}</DialogTitle
                    ><DialogDescription
                        >Select a non-monthly expense item and its expected
                        cost.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="save">
                    <div>
                        <label for="expense-item-name">Expense item</label>
                        <ItemNameSelect
                            v-model="form.expense_item_id"
                            v-model:new-item-name="form.expense_item_name"
                            :items="items"
                            :can-create="
                                page.props.householdAllowedItemIds === null &&
                                page.props.householdPermissions.includes(
                                    'item_create',
                                )
                            "
                        />
                        <InputError
                            :message="
                                form.errors.household_id ||
                                form.errors.expense_item_id ||
                                form.errors.expense_item_name
                            "
                        />
                        <p
                            v-if="!editing && existingActive"
                            class="mt-2 text-sm text-amber-700"
                        >
                            This item is already on the list.
                            <button
                                type="button"
                                class="font-medium underline"
                                @click="
                                    open = false;
                                    selectedItemId = existingActive.id;
                                "
                            >
                                View existing entry
                            </button>
                        </p>
                    </div>
                    <div>
                        <label for="shopping-expected">Expected amount</label
                        ><input
                            id="shopping-expected"
                            :value="form.expected_amount"
                            @input="
                                updateAmount(
                                    $event,
                                    form.expected_amount,
                                    (value) => (form.expected_amount = value),
                                )
                            "
                            inputmode="decimal"
                            required
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        /><InputError :message="form.errors.expected_amount" />
                    </div>
                    <Button
                        :disabled="
                            form.processing || (!editing && !!existingActive)
                        "
                        >Save item</Button
                    >
                </form></DialogContent
            ></Dialog
        >
        <Dialog
            :open="!!buying"
            @update:open="
                (v) => {
                    if (!v) buying = null;
                }
            "
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle
                        >Mark {{ buying?.item.name }} as bought</DialogTitle
                    ><DialogDescription
                        >This creates an occasional expense using the actual
                        amount.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="savePurchase">
                    <div>
                        <label for="purchase-amount">Actual amount</label
                        ><input
                            id="purchase-amount"
                            :value="purchase.amount"
                            @input="
                                updateAmount(
                                    $event,
                                    purchase.amount,
                                    (value) => (purchase.amount = value),
                                )
                            "
                            inputmode="decimal"
                            required
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        /><InputError :message="purchase.errors.amount" />
                    </div>
                    <div>
                        <label for="purchase-date">Date</label
                        ><DateInput
                            id="purchase-date"
                            v-model="purchase.expense_date"
                            required
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        /><InputError :message="purchase.errors.expense_date" />
                    </div>
                    <div>
                        <label for="purchase-notes">Notes (optional)</label
                        ><textarea
                            id="purchase-notes"
                            v-model="purchase.notes"
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        />
                    </div>
                    <Button :disabled="purchase.processing"
                        >Mark as bought</Button
                    >
                </form></DialogContent
            ></Dialog
        >
        <Dialog
            :open="!!deleting"
            @update:open="
                (v) => {
                    if (!v) deleting = null;
                }
            "
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle>Remove {{ deleting?.item.name }}?</DialogTitle
                    ><DialogDescription
                        >This removes the list entry. Any recorded expense
                        remains.</DialogDescription
                    ></DialogHeader
                >
                <div class="flex gap-3">
                    <Button variant="outline" @click="deleting = null"
                        >Cancel</Button
                    ><Button
                        variant="destructive"
                        :disabled="remove.processing"
                        @click="
                            remove.delete(`/shopping/${deleting?.id}`, {
                                onSuccess: () => (deleting = null),
                            })
                        "
                        >Remove</Button
                    >
                </div></DialogContent
            ></Dialog
        >
    </main>
</template>
