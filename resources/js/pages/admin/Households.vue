<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

type Household = { id: number; name: string; owner: string | null };
defineProps<{
    households: {
        data: Household[];
        links: { url: string | null; label: string; active: boolean }[];
    };
}>();
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Registered households', href: '/admin/households' },
        ],
    },
});
</script>

<template>
    <Head title="Registered households" />
    <main class="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <header>
            <p
                class="text-sm font-semibold tracking-wide text-emerald-700 uppercase dark:text-emerald-400"
            >
                System administration
            </p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight">
                Registered households
            </h1>
            <p class="mt-2 text-muted-foreground">
                See households registered in Xlite and their owners.
            </p>
        </header>
        <div
            class="overflow-x-auto rounded-xl border bg-card"
            role="region"
            aria-label="Registered households"
            tabindex="0"
        >
            <table class="w-full min-w-[520px] text-left text-sm">
                <thead class="bg-muted text-muted-foreground">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">
                            Household
                        </th>
                        <th scope="col" class="px-4 py-3 font-medium">Owner</th>
                    </tr>
                </thead>
                <tbody class="divide-y">
                    <tr
                        v-for="household in households.data"
                        :key="household.id"
                    >
                        <th scope="row" class="px-4 py-4 font-medium">
                            {{ household.name }}
                        </th>
                        <td class="px-4 py-4">
                            {{ household.owner ?? 'Unavailable' }}
                        </td>
                    </tr>
                    <tr v-if="!households.data.length">
                        <td colspan="2" class="px-4 py-6 text-muted-foreground">
                            No households have registered yet.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <nav
            v-if="households.links.length > 3"
            aria-label="Household pages"
            class="flex flex-wrap gap-2"
        >
            <template v-for="link in households.links" :key="link.label"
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
    </main>
</template>
