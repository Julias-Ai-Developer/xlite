<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import {
    ArrowUpRight,
    ChartNoAxesColumn,
    ReceiptText,
    Wallet,
} from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import DateInput from '@/components/DateInput.vue';
import { formatDate } from '@/lib/date';
import { currencyDigits, formatMoney } from '@/lib/money';
import { formatDateRange } from '@/lib/dateRange';
import { dashboard } from '@/routes';

type Household = { id: number; name: string; currency: string };
type Breakdown = { name: string; total: string };
type Expense = {
    id: number;
    amount: string;
    description: string | null;
    expense_date: string;
    item_name: string;
    payer: { name: string } | null;
};
const page = usePage();
const props = defineProps<{
    households: Household[];
    currentHousehold: Household | null;
    period: { from: string; to: string; preset: string };
    total: string;
    expenseCount: number;
    breakdown: Breakdown[];
    recentExpenses: Expense[];
}>();
const periodForm = useForm({ from: props.period.from, to: props.period.to });
const preset = ref(props.period.preset);
const periodLabel = computed(() =>
    formatDateRange(props.period.from, props.period.to, props.period.preset),
);
watch(
    () => props.period,
    (period) => {
        preset.value = period.preset;
        periodForm.from = period.from;
        periodForm.to = period.to;
        periodForm.clearErrors();
    },
);
function selectPeriod() {
    if (preset.value !== 'custom') {
        router.get(
            '/dashboard',
            { period: preset.value },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }
}
function applyPeriod() {
    periodForm.get('/dashboard', { preserveState: true, preserveScroll: true });
}
function switchHousehold(event: Event) {
    const id = (event.target as HTMLSelectElement).value;
    if (id && Number(id) !== props.currentHousehold?.id)
        router.post(`/households/${id}/select`);
}
function money(amount: string) {
    const currency = props.currentHousehold?.currency ?? 'UGX';
    return formatMoney(
        amount,
        currency,
        currencyDigits(currency, page.props.currencies),
    );
}
function percentage(amount: string) {
    return Number(props.total) > 0
        ? Math.max(
              0,
              Math.min(100, (Number(amount) / Number(props.total)) * 100),
          )
        : 0;
}
defineOptions({
    layout: { breadcrumbs: [{ title: 'Dashboard', href: dashboard() }] },
});
</script>

<template>
    <Head title="Dashboard" />
    <main class="w-full space-y-7 px-4 py-8 sm:px-6 lg:px-8">
        <header class="flex flex-wrap items-end justify-between gap-5">
            <div>
                <p
                    class="text-sm font-semibold tracking-wide text-emerald-700 uppercase dark:text-emerald-400"
                >
                    Your money, together
                </p>
                <h1
                    class="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl"
                >
                    Spending overview
                </h1>
                <p class="mt-2 text-muted-foreground">
                    See where your household's money goes.
                </p>
            </div>
            <Link
                v-if="
                    page.props.householdPermissions.includes('expense_create')
                "
                href="/expenses"
                class="inline-flex items-center gap-2 rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800"
                >Add an expense <ArrowUpRight class="size-4" aria-hidden="true"
            /></Link>
        </header>
        <section
            v-if="!currentHousehold"
            class="rounded-2xl border border-emerald-200 bg-emerald-50 p-6 dark:border-emerald-900 dark:bg-emerald-950/30"
        >
            <h2 class="text-lg font-semibold">Start with a household</h2>
            <p class="mt-2 text-sm text-muted-foreground">
                Create a household to track and review expenses together.
            </p>
            <Link
                href="/household"
                class="mt-4 inline-block rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white"
                >Set up household</Link
            >
        </section>
        <div class="space-y-7">
            <section
                v-if="currentHousehold"
                aria-label="Overview filters"
                class="rounded-2xl border bg-card p-5 sm:p-6"
            >
                <div class="flex flex-wrap items-end gap-4">
                    <div class="w-full sm:max-w-56">
                        <label
                            for="dashboard-household"
                            class="text-sm font-medium"
                            >Household</label
                        ><select
                            id="dashboard-household"
                            :value="currentHousehold.id"
                            class="mt-2 w-full rounded-md border bg-background px-3 py-2 text-sm"
                            @change="switchHousehold"
                        >
                            <option
                                v-for="household in households"
                                :key="household.id"
                                :value="household.id"
                            >
                                {{ household.name }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label
                            for="dashboard-period"
                            class="text-sm font-medium"
                            >Period</label
                        >
                        <select
                            id="dashboard-period"
                            v-model="preset"
                            class="mt-2 block rounded-md border bg-background px-3 py-2 text-sm"
                            @change="selectPeriod"
                        >
                            <option value="month">This month</option>
                            <option value="today">Today</option>
                            <option value="yesterday">Yesterday</option>
                            <option value="custom">Custom dates</option>
                        </select>
                    </div>
                    <form
                        v-if="preset === 'custom'"
                        class="flex flex-wrap items-end gap-3"
                        @submit.prevent="applyPeriod"
                    >
                        <div>
                            <label for="period-from" class="text-sm font-medium"
                                >From</label
                            ><DateInput
                                id="period-from"
                                v-model="periodForm.from"
                                required
                                class="mt-2 block rounded-md border bg-background px-3 py-2 text-sm"
                            /><InputError :message="periodForm.errors.from" />
                        </div>
                        <div>
                            <label for="period-to" class="text-sm font-medium"
                                >To</label
                            ><DateInput
                                id="period-to"
                                v-model="periodForm.to"
                                required
                                class="mt-2 block rounded-md border bg-background px-3 py-2 text-sm"
                            /><InputError :message="periodForm.errors.to" />
                        </div>
                        <button
                            :disabled="periodForm.processing"
                            class="rounded-md border px-4 py-2 text-sm font-medium hover:bg-muted disabled:opacity-50"
                        >
                            Apply
                        </button>
                    </form>
                </div>
            </section>
            <section
                aria-label="Spending summary"
                class="grid gap-4 sm:grid-cols-2"
            >
                <div
                    class="rounded-2xl border bg-emerald-800 p-6 text-white dark:bg-emerald-900"
                >
                    <div class="flex items-start justify-between">
                        <p class="text-sm font-medium text-emerald-100">
                            Total spending
                        </p>
                        <Wallet
                            class="size-5 text-emerald-200"
                            aria-hidden="true"
                        />
                    </div>
                    <p
                        class="mt-5 text-3xl font-semibold tracking-tight break-all"
                    >
                        {{ money(total) }}
                    </p>
                    <p class="mt-2 text-sm text-emerald-100">
                        {{ periodLabel }}
                    </p>
                </div>
                <div class="rounded-2xl border bg-card p-6">
                    <div class="flex items-start justify-between">
                        <p class="text-sm font-medium text-muted-foreground">
                            Expenses recorded
                        </p>
                        <ReceiptText
                            class="size-5 text-emerald-700 dark:text-emerald-400"
                            aria-hidden="true"
                        />
                    </div>
                    <p class="mt-5 text-3xl font-semibold tracking-tight">
                        {{ expenseCount }}
                    </p>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Active expenses in this period
                    </p>
                </div>
            </section>
            <div class="grid items-start gap-6 lg:grid-cols-2">
                <section
                    aria-labelledby="breakdown-heading"
                    class="rounded-2xl border bg-card p-6"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2
                                id="breakdown-heading"
                                class="text-lg font-semibold"
                            >
                                Spending by item
                            </h2>
                            <p class="mt-1 text-sm text-muted-foreground">
                                {{ periodLabel }}
                            </p>
                        </div>
                        <ChartNoAxesColumn
                            class="size-5 text-emerald-700 dark:text-emerald-400"
                            aria-hidden="true"
                        />
                    </div>
                    <p
                        v-if="!breakdown.length"
                        class="mt-6 rounded-lg bg-muted p-5 text-sm text-muted-foreground"
                    >
                        {{
                            currentHousehold
                                ? 'No spending in this period yet. Add an expense to see your breakdown.'
                                : 'Your item breakdown will appear after you create a household and record expenses.'
                        }}
                    </p>
                    <ul v-else class="mt-6 space-y-5">
                        <li v-for="item in breakdown" :key="item.name">
                            <div
                                class="flex items-baseline justify-between gap-4 text-sm"
                            >
                                <span class="font-medium break-words">{{
                                    item.name
                                }}</span
                                ><span class="shrink-0 font-semibold">{{
                                    money(item.total)
                                }}</span>
                            </div>
                            <div
                                class="mt-2 h-2.5 overflow-hidden rounded-full bg-muted"
                                aria-hidden="true"
                            >
                                <div
                                    class="h-full rounded-full bg-emerald-600"
                                    :style="{
                                        width: `${percentage(item.total)}%`,
                                    }"
                                />
                            </div>
                            <span
                                class="mt-1 block text-xs text-muted-foreground"
                                >{{ percentage(item.total).toFixed(1) }}% of
                                spending</span
                            >
                        </li>
                    </ul>
                </section>
                <section
                    aria-labelledby="recent-heading"
                    class="rounded-2xl border bg-card p-6"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <h2
                                id="recent-heading"
                                class="text-lg font-semibold"
                            >
                                Recent expenses
                            </h2>
                            <p class="mt-1 text-sm text-muted-foreground">
                                Latest entries in this period
                            </p>
                        </div>
                        <Link
                            :href="`/expenses?period=custom&from=${encodeURIComponent(period.from)}&to=${encodeURIComponent(period.to)}`"
                            class="shrink-0 text-sm font-medium text-emerald-700 underline dark:text-emerald-400"
                            >View all</Link
                        >
                    </div>
                    <p
                        v-if="!recentExpenses.length"
                        class="mt-6 rounded-lg bg-muted p-5 text-sm text-muted-foreground"
                    >
                        {{
                            currentHousehold
                                ? 'No expenses to show for this period.'
                                : 'Your recent expenses will appear here.'
                        }}
                    </p>
                    <ul v-else class="mt-4 divide-y">
                        <li
                            v-for="item in recentExpenses"
                            :key="item.id"
                            class="flex items-start justify-between gap-4 py-4"
                        >
                            <div class="min-w-0">
                                <p class="font-medium break-words">
                                    {{ item.item_name }}
                                </p>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    {{ formatDate(item.expense_date) }}
                                </p>
                            </div>
                            <span class="shrink-0 text-sm font-semibold">{{
                                money(item.amount)
                            }}</span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </main>
</template>
