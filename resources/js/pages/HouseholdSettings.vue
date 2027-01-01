<script setup lang="ts">
import { Head, useForm, router } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { House } from '@lucide/vue';

type Household = {
    id: number;
    name: string;
    currency: string;
    pivot: { role: string };
};
const props = defineProps<{
    households: Household[];
    createdHouseholdCount: number;
    currentHousehold: Household | null;
}>();
const form = useForm({ name: '' });
function createHousehold() {
    form.post('/households', { onSuccess: () => form.reset() });
}
function selectHousehold(event: Event) {
    const id = (event.target as HTMLSelectElement).value;
    if (id && Number(id) !== props.currentHousehold?.id)
        router.post(`/households/${id}/select`, { return_to: 'settings' });
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Household settings', href: '/household' }],
    },
});
</script>

<template>
    <Head title="Household settings" />

    <main class="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="max-w-2xl">
            <p
                class="text-sm font-semibold tracking-wide text-emerald-700 uppercase dark:text-emerald-400"
            >
                Your shared space
            </p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                Household settings
            </h1>
            <p class="mt-3 text-base leading-7 text-muted-foreground">
                Manage your household selection and create households.
            </p>
        </div>

        <section
            aria-labelledby="household-heading"
            class="mt-10 rounded-2xl border bg-card p-6 sm:p-8"
        >
            <div
                class="flex size-12 items-center justify-center rounded-xl bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
            >
                <House class="size-6" aria-hidden="true" />
            </div>
            <h2 id="household-heading" class="mt-5 text-xl font-semibold">
                {{
                    currentHousehold
                        ? 'Your household'
                        : 'Create your first household'
                }}
            </h2>
            <div v-if="currentHousehold" class="mt-4 max-w-sm">
                <label for="household" class="text-sm font-medium"
                    >Current household</label
                >
                <select
                    id="household"
                    :value="currentHousehold.id"
                    class="mt-2 w-full rounded-md border bg-background px-3 py-2"
                    @change="selectHousehold"
                >
                    <option
                        v-for="household in households"
                        :key="household.id"
                        :value="household.id"
                    >
                        {{ household.name }}
                    </option>
                </select>
                <p class="mt-2 text-sm text-muted-foreground">
                    Currency: {{ currentHousehold.currency }}.
                </p>
            </div>
            <form
                v-if="!currentHousehold && createdHouseholdCount < 2"
                class="mt-5 max-w-sm"
                @submit.prevent="createHousehold"
            >
                <label for="household-name" class="text-sm font-medium">{{
                    currentHousehold
                        ? 'Create another household'
                        : 'Household name'
                }}</label>
                <input
                    id="household-name"
                    v-model="form.name"
                    required
                    maxlength="255"
                    class="mt-2 w-full rounded-md border bg-background px-3 py-2"
                    placeholder="e.g. Our family"
                />
                <InputError :message="form.errors.name" class="mt-2" />
                <p class="mt-2 text-sm text-muted-foreground">
                    New households currently use UGX.
                </p>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="mt-4 rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700 disabled:opacity-50"
                >
                    Create household
                </button>
            </form>
            <p
                v-if="!currentHousehold && createdHouseholdCount >= 2"
                class="mt-5 text-sm text-muted-foreground"
            >
                You have created the maximum of two households. You can still
                join another household by invitation.
            </p>
        </section>

    </main>
</template>
