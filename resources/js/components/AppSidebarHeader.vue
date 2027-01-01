<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import SyncStatus from '@/components/SyncStatus.vue';
import { router, usePage } from '@inertiajs/vue3';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';
const page = usePage();
function switchHousehold(event: Event) {
    const select = event.target as HTMLSelectElement;
    const id = select.value;
    if (
        !navigator.onLine ||
        document.documentElement.dataset.offlineShell === 'true'
    ) {
        select.value = String(page.props.activeHouseholdId ?? '');
        return;
    }
    if (id && Number(id) !== page.props.activeHouseholdId && navigator.onLine)
        router.post(`/households/${id}/select`);
}

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/70 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4"
    >
        <div class="flex items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>
        <div class="ml-auto flex min-w-0 items-center gap-2">
            <select
                v-if="(page.props.householdChoices ?? []).length > 1"
                :value="page.props.activeHouseholdId ?? ''"
                :disabled="!page.props.activeHouseholdId"
                aria-label="Switch household"
                class="max-w-28 rounded-md border bg-background px-2 py-2 text-sm sm:max-w-48"
                @change="switchHousehold"
            >
                <option
                    v-for="household in page.props.householdChoices"
                    :key="household.id"
                    :value="household.id"
                >
                    {{ household.name }}
                </option>
            </select>
            <SyncStatus />
        </div>
    </header>
</template>
