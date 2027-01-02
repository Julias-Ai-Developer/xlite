<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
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
};
const props = defineProps<{
    household: { name: string; currency: string };
    items: { id: number; name: string }[];
    shopping: Row[];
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
const form = useForm({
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
                v-for="row in shopping"
                :key="row.id"
                class="flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-card p-5"
            >
                <div>
                    <h2 class="font-semibold">{{ row.item.name }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Expected {{ money(row.expected_amount) }} ·
                        {{ row.bought_at ? 'Bought' : 'To buy' }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-if="
                            !row.bought_at &&
                            page.props.householdPermissions.includes(
                                'shopping_manage',
                            )
                        "
                        variant="outline"
                        @click="edit(row)"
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
                        @click="buy(row)"
                        >Mark as bought</Button
                    ><Button
                        v-if="
                            page.props.householdPermissions.includes(
                                'shopping_manage',
                            )
                        "
                        variant="outline"
                        @click="deleting = row"
                        >Remove</Button
                    >
                </div>
            </article>
        </div>
        <Dialog v-model:open="open"
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle>{{
                        editing ? 'Edit shopping item' : 'Add shopping item'
                    }}</DialogTitle
                    ><DialogDescription
                        >Select an expense item and its expected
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
                                form.errors.expense_item_id ||
                                form.errors.expense_item_name
                            "
                        />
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
                    <Button :disabled="form.processing">Save item</Button>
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
                        ><input
                            id="purchase-date"
                            v-model="purchase.expense_date"
                            type="date"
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
