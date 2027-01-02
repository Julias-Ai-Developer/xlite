<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    LayoutGrid,
    CalendarDays,
    ShoppingBasket,
    ReceiptText,
    Tags,
    MoreHorizontal,
    House,
    Trash2,
    Settings,
    ShieldCheck,
    UsersRound,
    LogOut,
} from '@lucide/vue';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { toast } from 'vue-sonner';
import { logout } from '@/routes';

const page = usePage();
const open = ref(false);
const primary = [
    {
        title: 'Dashboard',
        module: 'dashboard',
        href: '/dashboard',
        icon: LayoutGrid,
    },
    {
        title: 'Expenses',
        module: 'expenses',
        href: '/expenses',
        icon: ReceiptText,
    },
    { title: 'Items', module: 'items', href: '/items', icon: Tags },
];
const mainItems = computed(() =>
    primary.filter((item) =>
        (page.props.householdModules ?? []).includes(item.module),
    ),
);
const moreItems = computed(() => {
    const items = [
        ...((page.props.householdModules ?? []).includes('bills')
            ? [{ title: 'Monthly bills', href: '/bills', icon: CalendarDays }]
            : []),
        ...((page.props.householdModules ?? []).includes('shopping')
            ? [
                  {
                      title: 'Shopping list',
                      href: '/shopping',
                      icon: ShoppingBasket,
                  },
              ]
            : []),
        ...((page.props.householdModules ?? []).includes('trash')
            ? [{ title: 'Trash', href: '/trash', icon: Trash2 }]
            : []),
        ...(!page.props.hasHousehold ||
        (page.props.householdModules ?? []).includes('household')
            ? [{ title: 'Household settings', href: '/household', icon: House }]
            : []),
        {
            title: 'Profile settings',
            href: '/settings/profile',
            icon: Settings,
        },
    ];
    if (page.props.auth.user?.is_system_admin)
        items.push({
            title: 'Registered households',
            href: '/admin/households',
            icon: ShieldCheck,
        });
    if (page.props.isHouseholdOwner)
        items.push({
            title: 'People & permissions',
            href: '/people',
            icon: UsersRound,
        });
    return items;
});
function navigate(event: MouseEvent, path: string) {
    if (
        navigator.onLine &&
        document.documentElement.dataset.offlineShell !== 'true'
    )
        return;
    event.preventDefault();
    event.stopPropagation();
    if (path === '/expenses') {
        if (location.pathname !== '/expenses') location.assign('/expenses');
    } else toast.info('Reconnect to open this page.');
}
function handleLogout(event: MouseEvent) {
    if (
        !navigator.onLine ||
        document.documentElement.dataset.offlineShell === 'true'
    ) {
        event.preventDefault();
        event.stopPropagation();
        toast.info('Reconnect to log out.');
        return;
    }
    localStorage.removeItem('xlite-offline-context');
    localStorage.removeItem('xlite-offline-page');
    router.flushAll();
}
</script>

<template>
    <nav
        aria-label="Mobile navigation"
        class="fixed inset-x-0 bottom-0 z-40 flex border-t bg-background pb-[env(safe-area-inset-bottom)] shadow-[0_-2px_12px_rgba(0,0,0,0.05)] md:hidden"
    >
        <Link
            v-for="item in mainItems"
            :key="item.href"
            :href="item.href"
            :aria-current="page.url.startsWith(item.href) ? 'page' : undefined"
            class="flex min-h-16 flex-1 flex-col items-center justify-center gap-1 px-1 text-xs text-muted-foreground"
            :class="{
                'font-semibold text-emerald-700': page.url.startsWith(
                    item.href,
                ),
            }"
            @click.capture="navigate($event, item.href)"
            ><component :is="item.icon" class="size-5" aria-hidden="true" />{{
                item.title
            }}</Link
        >
        <button
            type="button"
            class="flex min-h-16 flex-1 flex-col items-center justify-center gap-1 px-1 text-xs text-muted-foreground"
            @click="open = true"
        >
            <MoreHorizontal class="size-5" aria-hidden="true" />More
        </button>
    </nav>
    <Dialog v-model:open="open"
        ><DialogContent
            class="top-auto bottom-0 max-h-[85dvh] translate-y-0 overflow-y-auto rounded-b-none pb-[max(1.5rem,env(safe-area-inset-bottom))] sm:top-1/2 sm:bottom-auto sm:-translate-y-1/2 sm:rounded-lg"
            ><DialogHeader><DialogTitle>More</DialogTitle></DialogHeader>
            <div class="grid gap-1">
                <Link
                    v-for="item in moreItems"
                    :key="item.href"
                    :href="item.href"
                    class="flex min-h-12 items-center gap-3 rounded-md px-3 text-sm hover:bg-accent"
                    @click.capture="navigate($event, item.href)"
                    @click="open = false"
                    ><component
                        :is="item.icon"
                        class="size-5"
                        aria-hidden="true"
                    />{{ item.title }}</Link
                >
                <Link
                    :href="logout()"
                    as="button"
                    class="flex min-h-12 items-center gap-3 rounded-md px-3 text-left text-sm hover:bg-accent"
                    @click.capture="handleLogout"
                    ><LogOut class="size-5" aria-hidden="true" />Log out</Link
                >
            </div></DialogContent
        ></Dialog
    >
</template>
