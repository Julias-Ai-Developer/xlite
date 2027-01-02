<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { currencyDigits } from '@/lib/money';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const page = usePage();
const props = defineProps<{
    household: {
        id: number;
        name: string;
        currency: string;
        pivot: { role: string };
    } | null;
    expenseCount: number;
    planningCount: number;
}>();
const form = useForm({
    household_id: props.household?.id ?? 0,
    source_currency: props.household?.currency ?? 'UGX',
    currency: props.household?.currency ?? 'UGX',
    expense_count: props.expenseCount,
    rate: '',
    confirmation: false,
});
const confirmationOpen = ref(false);
const changed = computed(() => form.currency !== props.household?.currency);
const targetPrecision = computed(() =>
    currencyDigits(form.currency, page.props.currencies),
);
const smallestUnit = computed(() =>
    targetPrecision.value === 0
        ? `1 ${form.currency}`
        : `0.${'0'.repeat(targetPrecision.value - 1)}1 ${form.currency}`,
);
watch(
    () => props.household?.currency,
    (currency) => {
        if (currency) {
            form.source_currency = currency;
            form.currency = currency;
        }
    },
);
watch(
    () => props.expenseCount,
    (count) => {
        form.expense_count = count;
        form.confirmation = false;
    },
);
watch(
    () => [form.currency, form.rate],
    () => {
        form.confirmation = false;
    },
);
function requestSave() {
    form.clearErrors();
    if (props.expenseCount + props.planningCount > 0)
        confirmationOpen.value = true;
    else save();
}
function save() {
    form.patch('/settings/currency', {
        preserveScroll: true,
        onSuccess: () => {
            confirmationOpen.value = false;
            form.reset('rate', 'confirmation');
        },
    });
}
defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Currency', href: '/settings/currency' }],
    },
});
</script>

<template>
    <Head title="Currency" />
    <section class="space-y-6">
        <Heading
            variant="small"
            title="Currency"
            description="Set the currency used by your current household."
        />
        <div v-if="!household" class="rounded-lg border p-4">
            <p class="text-sm text-muted-foreground">
                Create or join a household to choose its currency.
            </p>
            <Link href="/household" class="mt-3 inline-block text-sm underline"
                >Go to household setup</Link
            >
        </div>
        <template v-else>
            <div>
                <p class="text-sm font-medium">Current household</p>
                <p class="mt-1 text-sm text-muted-foreground">
                    {{ household.name }}
                </p>
            </div>
            <form class="space-y-4" @submit.prevent="requestSave">
                <div class="grid gap-2">
                    <label for="household-currency" class="text-sm font-medium"
                        >Household currency</label
                    ><select
                        id="household-currency"
                        v-model="form.currency"
                        :disabled="
                            household.pivot.role !== 'owner' || form.processing
                        "
                        class="w-full max-w-sm rounded-md border bg-background px-3 py-2 disabled:opacity-60"
                    >
                        <option
                            v-for="currency in page.props.currencies"
                            :key="currency.code"
                            :value="currency.code"
                        >
                            {{ currency.code }} — {{ currency.name }}
                        </option></select
                    ><InputError :message="form.errors.currency" />
                </div>
                <p
                    v-if="household.pivot.role !== 'owner'"
                    class="text-sm text-muted-foreground"
                >
                    Only the household owner can change its currency.
                </p>
                <template v-else
                    ><div
                        v-if="changed && expenseCount + planningCount > 0"
                        class="space-y-2"
                    >
                        <label for="exchange-rate" class="text-sm font-medium"
                            >Exchange rate: 1 {{ household.currency }} = how
                            many {{ form.currency }}?</label
                        ><input
                            id="exchange-rate"
                            v-model="form.rate"
                            required
                            inputmode="decimal"
                            maxlength="25"
                            placeholder="e.g. 1.25"
                            class="block w-full max-w-sm rounded-md border bg-background px-3 py-2"
                        />
                        <p class="text-sm text-muted-foreground">
                            Enter the rate as a positive decimal, without
                            commas. It applies to {{ expenseCount }} active and
                            trashed
                            {{
                                expenseCount === 1 ? 'expense' : 'expenses'
                            }}
                            and {{ planningCount }} planned amounts.
                        </p>
                        <InputError :message="form.errors.rate" />
                    </div>
                    <p v-else class="text-sm text-muted-foreground">
                        When expenses exist, changing currency converts them
                        using a rate you enter.
                    </p>
                    <Button :disabled="form.processing || !changed"
                        >Continue</Button
                    ></template
                >
            </form>
            <Dialog
                v-model:open="confirmationOpen"
                @update:open="
                    (open) => {
                        if (!open) form.confirmation = false;
                    }
                "
                ><DialogContent
                    ><DialogHeader
                        ><DialogTitle>Convert household expenses?</DialogTitle
                        ><DialogDescription
                            >Convert {{ expenseCount }} active and trashed
                            {{
                                expenseCount === 1 ? 'expense' : 'expenses'
                            }}
                            and {{ planningCount }} planned amounts from
                            {{ household.currency }} to {{ form.currency }} at 1
                            {{ household.currency }} =
                            {{ form.rate }}
                            {{ form.currency }}.</DialogDescription
                        ></DialogHeader
                    >
                    <div class="space-y-4">
                        <p class="text-sm text-muted-foreground">
                            Each expense is rounded individually to the nearest
                            {{ smallestUnit }}; halfway values round up. This
                            may change totals through rounding. Permanently
                            deleted expenses cannot be converted.
                        </p>
                        <label class="flex items-start gap-2 text-sm"
                            ><input
                                v-model="form.confirmation"
                                type="checkbox"
                                class="mt-1"
                            />
                            I understand the conversion changes these expense
                            amounts.</label
                        ><InputError
                            :message="
                                form.errors.confirmation ||
                                form.errors.rate ||
                                form.errors.currency
                            "
                        />
                        <div class="flex justify-end gap-3">
                            <Button
                                type="button"
                                variant="outline"
                                @click="confirmationOpen = false"
                                >Cancel</Button
                            ><Button
                                type="button"
                                :disabled="
                                    !form.confirmation || form.processing
                                "
                                @click="save"
                                >Convert and save</Button
                            >
                        </div>
                    </div></DialogContent
                ></Dialog
            >
        </template>
    </section>
</template>
