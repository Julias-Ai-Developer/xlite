<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { ChevronDown } from '@lucide/vue';
import AccountMenu from '@/components/AccountMenu.vue';
import SyncStatus from '@/components/SyncStatus.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

const props = withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItem[] }>(), {
    breadcrumbs: () => [],
});
const page = usePage();
const connected = ref(
    navigator.onLine &&
        document.documentElement.dataset.offlineShell !== 'true',
);
const titles: Record<string, string> = {
    '/dashboard': 'Dashboard',
    '/expenses': 'Expenses',
    '/items': 'Expense items',
    '/bills': 'Monthly bills',
    '/shopping': 'Shopping list',
    '/trash': 'Trash',
    '/household': 'Household settings',
    '/people': 'People & permissions',
    '/admin/households': 'Registered households',
    '/settings/profile': 'Profile',
    '/settings/currency': 'Currency',
    '/settings/security': 'Security',
    '/settings/appearance': 'Appearance',
    '/settings/multiple-households': 'Multiple households',
};
const title = computed(
    () =>
        props.breadcrumbs.at(-1)?.title ??
        titles[page.url.split('?')[0]] ??
        'XLite',
);
function updateConnection() {
    connected.value =
        navigator.onLine &&
        document.documentElement.dataset.offlineShell !== 'true';
}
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
    if (id && Number(id) !== page.props.activeHouseholdId)
        router.post(`/households/${id}/select`);
}
onMounted(() => {
    for (const event of [
        'online',
        'offline',
        'xlite-connection-failed',
        'xlite-connection-restored',
    ])
        window.addEventListener(event, updateConnection);
});
onUnmounted(() => {
    for (const event of [
        'online',
        'offline',
        'xlite-connection-failed',
        'xlite-connection-restored',
    ])
        window.removeEventListener(event, updateConnection);
});
</script>

<template>
    <header
        class="sticky top-0 z-30 flex min-h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/70 bg-background/95 px-3 pt-[env(safe-area-inset-top)] backdrop-blur-md sm:px-4 md:pt-0"
    >
        <div class="flex min-w-0 flex-1 items-center gap-2">
            <SidebarTrigger class="-ml-1 hidden shrink-0 md:flex" />
            <span
                class="shrink-0 text-base font-bold tracking-tight text-emerald-700 md:hidden"
                >XLite</span
            >
            <span class="hidden truncate text-sm font-semibold md:inline">{{
                title
            }}</span>
            <div
                v-if="(page.props.householdChoices ?? []).length"
                class="relative max-w-44 min-w-0 md:hidden"
            >
                <select
                    :value="page.props.activeHouseholdId ?? ''"
                    :disabled="!connected || !page.props.activeHouseholdId"
                    aria-label="Switch household"
                    :title="
                        connected
                            ? 'Switch household'
                            : 'Reconnect to switch household'
                    "
                    class="min-h-11 w-full cursor-pointer appearance-none truncate rounded-md bg-transparent py-2 pr-6 pl-1 text-sm font-medium disabled:cursor-not-allowed disabled:opacity-70"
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
                <ChevronDown
                    class="pointer-events-none absolute top-1/2 right-1 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
            </div>
        </div>
        <div class="flex shrink-0 items-center justify-end gap-1 sm:gap-2">
            <div
                v-if="(page.props.householdChoices ?? []).length"
                class="relative hidden max-w-52 md:block"
            >
                <select
                    :value="page.props.activeHouseholdId ?? ''"
                    :disabled="!connected || !page.props.activeHouseholdId"
                    aria-label="Switch household"
                    :title="
                        connected
                            ? 'Switch household'
                            : 'Reconnect to switch household'
                    "
                    class="min-h-10 w-full cursor-pointer appearance-none truncate rounded-md border bg-background py-2 pr-8 pl-3 text-sm disabled:cursor-not-allowed disabled:opacity-70"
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
                <ChevronDown
                    class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
            </div>
            <SyncStatus />
            <AccountMenu />
        </div>
    </header>
</template>
