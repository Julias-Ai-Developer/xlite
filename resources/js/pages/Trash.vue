<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { RotateCcw, Trash2 } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/date';
import { toast } from 'vue-sonner';
import { currencyDigits, formatMoney } from '@/lib/money';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Item = {
    id: number;
    amount: string;
    expense_date: string;
    description: string | null;
    item_name: string;
};
type Page = {
    data: Item[];
    links: { url: string | null; label: string; active: boolean }[];
};
const page = usePage();
const props = defineProps<{
    household: {
        name: string;
        currency: string;
        pivot: { role: string };
    } | null;
    trashed: Page | null;
}>();
const selected = ref<Item | null>(null);
const deleteForm = useForm({ confirmation: false });
function restore(id: number) {
    router.post(
        `/expenses/${id}/restore`,
        {},
        {
            preserveScroll: true,
            onError: (errors) =>
                toast.error(
                    errors.expense ?? 'Could not restore this expense.',
                ),
        },
    );
}
function closeDialog() {
    selected.value = null;
    deleteForm.reset();
    deleteForm.clearErrors();
}
function forceDelete() {
    if (selected.value)
        deleteForm.delete(`/expenses/${selected.value.id}/permanent`, {
            preserveScroll: true,
            onSuccess: closeDialog,
        });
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
    <Head title="Trash" />
    <main class="w-full space-y-7 px-4 py-8 sm:px-6 lg:px-8">
        <header>
            <p
                class="text-sm font-semibold tracking-wide text-emerald-700 uppercase dark:text-emerald-400"
            >
                {{ household?.name ?? 'Your household' }}
            </p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight">Trash</h1>
            <p class="mt-2 max-w-2xl text-muted-foreground">
                Restore expenses removed by mistake. They stay here until the
                household owner permanently deletes them.
            </p>
        </header>
        <div v-if="!household" class="rounded-xl border bg-card p-6">
            <p>Create a household to start tracking expenses.</p>
            <Link
                href="/household"
                class="mt-3 inline-block text-emerald-700 underline dark:text-emerald-400"
                >Set up household</Link
            >
        </div>
        <section
            v-else
            aria-labelledby="trashed-heading"
            class="rounded-2xl border bg-card p-6"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="trashed-heading" class="text-xl font-semibold">
                    Trashed expenses
                </h2>
                <Link
                    href="/expenses"
                    class="text-sm text-emerald-700 underline dark:text-emerald-400"
                    >Back to expenses</Link
                >
            </div>
            <div
                v-if="!trashed?.data.length"
                class="mt-5 rounded-xl bg-muted p-7 text-center"
            >
                <Trash2
                    class="mx-auto size-6 text-muted-foreground"
                    aria-hidden="true"
                />
                <p class="mt-3 font-medium">Trash is empty</p>
                <p class="mt-1 text-sm text-muted-foreground">
                    Expenses you move to Trash will appear here.
                </p>
            </div>
            <ul v-else class="mt-4 divide-y">
                <li
                    v-for="item in trashed.data"
                    :key="item.id"
                    class="flex flex-wrap items-center justify-between gap-4 py-4"
                >
                    <div>
                        <p class="font-medium">
                            {{ item.item_name }}
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ formatDate(item.expense_date) }} ·
                            {{ money(item.amount) }}
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon-sm"
                            :aria-label="`Restore ${item.item_name}`"
                            v-if="
                                page.props.householdPermissions.includes(
                                    'expense_restore',
                                )
                            "
                            title="Restore expense"
                            @click="restore(item.id)"
                        >
                            <RotateCcw aria-hidden="true" />
                        </Button>
                        <Button
                            v-if="household.pivot.role === 'owner'"
                            type="button"
                            variant="outline"
                            size="icon-sm"
                            class="text-destructive hover:text-destructive"
                            :aria-label="`Permanently delete ${item.item_name}`"
                            title="Permanently delete expense"
                            @click="selected = item"
                        >
                            <Trash2 aria-hidden="true" />
                        </Button>
                    </div>
                </li>
            </ul>
            <nav
                v-if="trashed && trashed.links.length > 3"
                aria-label="Trash pages"
                class="mt-4 flex flex-wrap gap-2"
            >
                <template v-for="link in trashed.links" :key="link.label"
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
        <Dialog
            :open="selected !== null"
            @update:open="
                (open) => {
                    if (!open) closeDialog();
                }
            "
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle>Permanently delete expense?</DialogTitle
                    ><DialogDescription
                        >This will permanently delete
                        {{ selected?.item_name }}
                        and cannot be undone.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="forceDelete">
                    <label class="flex items-start gap-2 text-sm"
                        ><input
                            v-model="deleteForm.confirmation"
                            required
                            type="checkbox"
                            class="mt-1"
                        />
                        I understand this expense cannot be restored.</label
                    >
                    <div class="flex justify-end gap-3">
                        <button
                            type="button"
                            class="rounded-md border px-4 py-2 text-sm"
                            @click="closeDialog"
                        >
                            Cancel</button
                        ><button
                            :disabled="deleteForm.processing"
                            class="rounded-md bg-destructive px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                        >
                            Delete permanently
                        </button>
                    </div>
                </form></DialogContent
            ></Dialog
        >
    </main>
</template>
