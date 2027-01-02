<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import InputError from '@/components/InputError.vue';
import DateInput from '@/components/DateInput.vue';
import { formatDate, formatMonth } from '@/lib/date';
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

type Bill = {
    id: number;
    expense_item_id: number;
    item: { name: string };
    expected_amount: string;
    due_day: number;
    start_month: string;
    paid: string;
    status: string;
    due_date: string;
    next_unpaid_month: string | null;
    end_month: string | null;
    periods: { effective_month: string; amount: string }[];
    paid_months: Record<string, string>;
};
const props = defineProps<{
    household: { id: number; name: string; currency: string };
    month: string;
    bills: Bill[];
    overdue: {
        bill_id: number;
        name: string;
        month: string;
        remaining: string;
    }[];
    items: { id: number; name: string }[];
}>();
const page = usePage();
const digits = currencyDigits(props.household.currency, page.props.currencies);
const money = (v: string) => formatMoney(v, props.household.currency, digits);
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
const editing = ref<Bill | null>(null);
const showBill = ref(false);
const paying = ref<Bill | null>(null);
const ending = ref<Bill | null>(null);
const endForm = useForm({ end_month: '' });
function openEnd(b: Bill) {
    ending.value = b;
    endForm.clearErrors();
    endForm.end_month = b.end_month?.slice(0, 7) ?? props.month;
}
function saveEnd() {
    if (ending.value)
        endForm.patch(`/bills/${ending.value.id}/end`, {
            onSuccess: () => (ending.value = null),
        });
}

const bill = useForm({
    household_id: props.household.id,
    expense_item_id: '',
    expense_item_name: '',
    effective_month: props.month,
    expected_amount: '',
    due_day: 1,
    start_month: props.month,
});
const now = new Date();
const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
const payment = useForm({
    expense_date: today,
    notes: '',
    amount: '',
    start_month: props.month,
    allocations: [] as { month: string; amount: string }[],
});
function openBill(b?: Bill) {
    editing.value = b ?? null;
    bill.household_id = props.household.id;
    bill.clearErrors();
    bill.expense_item_id = b ? String(b.expense_item_id) : '';
    bill.expense_item_name = '';
    bill.effective_month = props.month;
    bill.expected_amount = b
        ? formatAmountInput(
              minorToInput(b.expected_amount, props.household.currency, digits),
              props.household.currency,
              digits,
          )
        : '';
    bill.due_day = b?.due_day ?? 1;
    bill.start_month = b?.start_month.slice(0, 7) ?? props.month;
    showBill.value = true;
}
function saveBill() {
    bill.transform((d) => ({
        ...d,
        expected_amount: parseAmountInput(
            d.expected_amount,
            props.household.currency,
            digits,
        ),
    }));
    if (editing.value)
        bill.put(`/bills/${editing.value.id}`, {
            onSuccess: () => (showBill.value = false),
        });
    else bill.post('/bills', { onSuccess: () => (showBill.value = false) });
}
function nextMonth(month: string): string {
    const [y, m] = month.split('-').map(Number);
    return m === 12 ? `${y + 1}-01` : `${y}-${String(m + 1).padStart(2, '0')}`;
}
function dueFor(b: Bill, month: string): bigint {
    const period = [...b.periods]
        .filter((p) => p.effective_month.slice(0, 7) <= month)
        .sort((a, c) => c.effective_month.localeCompare(a.effective_month))[0];
    return BigInt(period?.amount ?? b.expected_amount);
}
const preview = computed(() => {
    if (
        !paying.value ||
        !payment.start_month ||
        payment.start_month < paying.value.start_month.slice(0, 7)
    )
        return [];
    const raw = parseAmountInput(
        payment.amount,
        props.household.currency,
        digits,
    );
    if (!/^(0|[1-9]\d*)(?:\.\d+)?$/.test(raw)) return [];
    const [whole, fraction = ''] = raw.split('.');
    if (fraction.length > digits || whole.length > 15) return [];
    let left = BigInt(whole + fraction.padEnd(digits, '0'));
    if (left <= 0n || String(left).length > 15) return [];
    let month = payment.start_month;
    const rows: { month: string; amount: string }[] = [];
    for (let i = 0; i < 120 && left > 0n; i++, month = nextMonth(month)) {
        if (
            paying.value.end_month &&
            month > paying.value.end_month.slice(0, 7)
        )
            break;
        const remaining =
            dueFor(paying.value, month) -
            BigInt(paying.value.paid_months[`${month}-01`] ?? '0');
        if (remaining <= 0n) continue;
        const amount = remaining < left ? remaining : left;
        rows.push({ month, amount: String(amount) });
        left -= amount;
    }
    return left > 0n ? [] : rows;
});
function openPayment(b: Bill) {
    paying.value = b;
    payment.clearErrors();
    payment.expense_date = today;
    payment.notes = '';
    payment.start_month = b.next_unpaid_month ?? '';
    if (!payment.start_month) return;
    const remainder =
        dueFor(b, payment.start_month) -
        BigInt(b.paid_months[`${payment.start_month}-01`] ?? '0');
    payment.amount = formatAmountInput(
        minorToInput(
            String(remainder > 0n ? remainder : dueFor(b, payment.start_month)),
            props.household.currency,
            digits,
        ),
        props.household.currency,
        digits,
    );
}
function pay() {
    if (!paying.value || !preview.value.length) return;
    payment.allocations = preview.value.map((a) => ({
        month: a.month,
        amount: minorToInput(a.amount, props.household.currency, digits),
    }));
    payment.transform((d) => ({
        ...d,
        amount: parseAmountInput(d.amount, props.household.currency, digits),
    }));
    payment.post(`/bills/${paying.value.id}/payments`, {
        onSuccess: () => (paying.value = null),
    });
}
</script>
<template>
    <Head title="Monthly bills" />
    <main class="w-full space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm font-semibold text-emerald-700">
                    {{ household.name }}
                </p>
                <h1 class="mt-2 text-3xl font-semibold">Monthly bills</h1>
                <p class="mt-2 text-muted-foreground">
                    Track what's due and record payments for one or more months.
                </p>
            </div>
            <Button v-if="page.props.isHouseholdOwner" @click="openBill()"
                >Add monthly bill</Button
            >
        </header>
        <div>
            <label for="bill-month" class="mr-3 text-sm font-medium"
                >Month</label
            ><input
                id="bill-month"
                type="month"
                :value="month"
                class="rounded-md border bg-background px-3 py-2"
                @change="
                    router.get(
                        '/bills',
                        { month: ($event.target as HTMLInputElement).value },
                        { preserveState: true },
                    )
                "
            />
        </div>
        <section
            v-if="overdue.length"
            class="space-y-2 rounded-xl border border-amber-300 bg-amber-50 p-4 text-amber-950"
        >
            <h2 class="font-semibold">Unpaid from previous months</h2>
            <p class="text-sm">
                Select a month to view and pay its outstanding bills.
            </p>
            <button
                v-for="entry in overdue"
                :key="`${entry.bill_id}-${entry.month}`"
                type="button"
                class="block text-left text-sm underline"
                @click="
                    router.get(
                        '/bills',
                        { month: entry.month },
                        { preserveState: true },
                    )
                "
            >
                {{ entry.name }} · {{ formatMonth(entry.month) }} ·
                {{ money(entry.remaining) }} remaining
            </button>
        </section>
        <div
            v-if="!bills.length"
            class="rounded-xl border bg-card p-8 text-center text-muted-foreground"
        >
            No monthly bills yet.
        </div>
        <div v-else class="space-y-3">
            <article
                v-for="b in bills"
                :key="b.id"
                class="flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-card p-5"
            >
                <div>
                    <h2 class="font-semibold">{{ b.item.name }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Due {{ formatDate(b.due_date) }} · Expected
                        {{ money(b.expected_amount) }} · Paid
                        {{ money(b.paid) }}
                    </p>
                    <span
                        class="mt-2 inline-block rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-800"
                        >{{ b.status }}</span
                    >
                </div>
                <div class="flex gap-2">
                    <Button
                        v-if="page.props.isHouseholdOwner"
                        variant="outline"
                        @click="openBill(b)"
                        >Edit</Button
                    ><Button
                        v-if="page.props.isHouseholdOwner"
                        variant="outline"
                        @click="openEnd(b)"
                        >{{ b.end_month ? 'Change end' : 'End bill' }}</Button
                    ><Button
                        v-if="
                            b.status !== 'Not started' &&
                            b.next_unpaid_month !== null &&
                            page.props.householdPermissions.includes(
                                'bill_pay',
                            ) &&
                            page.props.householdPermissions.includes(
                                'expense_create',
                            )
                        "
                        @click="openPayment(b)"
                        >Record payment</Button
                    >
                </div>
            </article>
        </div>
        <Dialog
            :open="!!ending"
            @update:open="
                (v) => {
                    if (!v) ending = null;
                }
            "
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle>End {{ ending?.item.name }}</DialogTitle
                    ><DialogDescription
                        >The bill remains due through the selected month.
                        Previous payments and unpaid balances are kept. Clear
                        the month to reactivate it.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="saveEnd">
                    <div>
                        <label for="bill-end-month">Final month</label
                        ><input
                            id="bill-end-month"
                            v-model="endForm.end_month"
                            type="month"
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        /><InputError :message="endForm.errors.end_month" />
                    </div>
                    <Button :disabled="endForm.processing">Save</Button>
                </form></DialogContent
            ></Dialog
        >
        <Dialog v-model:open="showBill"
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle>{{
                        editing ? 'Edit monthly bill' : 'Add monthly bill'
                    }}</DialogTitle
                    ><DialogDescription
                        >Choose a monthly item, expected amount and due day. For
                        shorter months, the last day is used.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="saveBill">
                    <div>
                        <label for="expense-item-name">Expense item</label>
                        <div
                            v-if="editing"
                            class="mt-1 rounded-md border bg-muted px-3 py-2"
                        >
                            {{ editing.item.name }}
                        </div>
                        <ItemNameSelect
                            v-else
                            v-model="bill.expense_item_id"
                            v-model:new-item-name="bill.expense_item_name"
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
                                bill.errors.household_id ||
                                bill.errors.expense_item_id ||
                                bill.errors.expense_item_name
                            "
                        />
                    </div>
                    <div>
                        <label for="bill-amount">Expected amount</label
                        ><input
                            id="bill-amount"
                            :value="bill.expected_amount"
                            @input="
                                updateAmount(
                                    $event,
                                    bill.expected_amount,
                                    (value) => (bill.expected_amount = value),
                                )
                            "
                            inputmode="decimal"
                            required
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        /><InputError :message="bill.errors.expected_amount" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="bill-day">Due day</label
                            ><input
                                id="bill-day"
                                v-model.number="bill.due_day"
                                type="number"
                                min="1"
                                max="31"
                                required
                                class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                            /><InputError :message="bill.errors.due_day" />
                        </div>
                        <div>
                            <label for="bill-start">Start month</label
                            ><input
                                id="bill-start"
                                v-model="bill.start_month"
                                :disabled="!!editing"
                                type="month"
                                required
                                class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                            /><InputError :message="bill.errors.start_month" />
                        </div>
                    </div>
                    <div v-if="editing">
                        <label for="bill-effective">Amount effective from</label
                        ><input
                            id="bill-effective"
                            v-model="bill.effective_month"
                            type="month"
                            required
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        /><InputError :message="bill.errors.effective_month" />
                    </div>
                    <Button :disabled="bill.processing">Save bill</Button>
                </form></DialogContent
            ></Dialog
        >
        <Dialog
            :open="!!paying"
            @update:open="
                (v) => {
                    if (!v) paying = null;
                }
            "
            ><DialogContent class="max-h-[90dvh] overflow-y-auto"
                ><DialogHeader
                    ><DialogTitle>Pay {{ paying?.item.name }}</DialogTitle
                    ><DialogDescription
                        >Enter the total paid and review how it will be
                        allocated across unpaid months.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="pay">
                    <div>
                        <label for="bill-paid-date">Payment date</label
                        ><DateInput
                            id="bill-paid-date"
                            v-model="payment.expense_date"
                            required
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        /><InputError :message="payment.errors.expense_date" />
                    </div>
                    <div>
                        <label for="payment-amount">Total paid</label
                        ><input
                            id="payment-amount"
                            :value="payment.amount"
                            @input="
                                updateAmount(
                                    $event,
                                    payment.amount,
                                    (value) => (payment.amount = value),
                                )
                            "
                            inputmode="decimal"
                            required
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        /><InputError :message="payment.errors.amount" />
                    </div>
                    <div>
                        <label for="payment-start">Next unpaid month</label>
                        <input
                            id="payment-start"
                            :value="payment.start_month"
                            type="month"
                            readonly
                            class="mt-1 w-full rounded-md border bg-muted px-3 py-2"
                        />
                        <InputError :message="payment.errors.start_month" />
                    </div>
                    <div class="rounded-lg bg-muted p-4">
                        <p class="font-medium">Payment allocation</p>
                        <p
                            v-if="!preview.length"
                            class="mt-2 text-sm text-muted-foreground"
                        >
                            Enter a valid amount and start month to preview up
                            to 120 months.
                        </p>
                        <div
                            v-for="row in preview"
                            :key="row.month"
                            class="mt-2 flex justify-between gap-3 text-sm"
                        >
                            <span>{{ formatMonth(row.month) }}</span
                            ><span>{{ money(row.amount) }}</span>
                        </div>
                    </div>
                    <div>
                        <label for="bill-notes">Notes (optional)</label
                        ><textarea
                            id="bill-notes"
                            v-model="payment.notes"
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        />
                    </div>
                    <Button :disabled="payment.processing || !preview.length"
                        >Record payment</Button
                    >
                </form></DialogContent
            ></Dialog
        >
    </main>
</template>
