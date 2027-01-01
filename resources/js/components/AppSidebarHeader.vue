<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import SyncStatus from '@/components/SyncStatus.vue';
import AccountMenu from '@/components/AccountMenu.vue';
import { router, usePage } from '@inertiajs/vue3';
import { SidebarTrigger, useSidebar } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';
const page = usePage();
const { isMobile } = useSidebar();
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
        class="sticky top-0 z-30 flex min-h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/70 bg-background/95 px-4 pt-[env(safe-area-inset-top)] backdrop-blur-md transition-[width,height] md:static md:h-16 md:min-h-0 md:pt-0 md:group-has-data-[collapsible=icon]/sidebar-wrapper:h-12"
    >
        <div class="flex shrink-0 items-center gap-2">
            <SidebarTrigger v-if="!isMobile" class="-ml-1" />
            <span
                v-else
                class="text-base font-bold tracking-tight text-emerald-700"
                >XLite</span
            >
            <template v-if="!isMobile && breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>
        <div class="ml-auto flex min-w-0 items-center justify-end gap-2">
            <select
                v-if="(page.props.householdChoices ?? []).length > 1"
                :value="page.props.activeHouseholdId ?? ''"
                :disabled="!page.props.activeHouseholdId"
                aria-label="Switch household"
                class="w-24 min-w-0 rounded-md border bg-background px-2 py-2 text-sm sm:w-48"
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
            <AccountMenu />
        </div>
    </header>
</template>
