<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    House,
    CalendarDays,
    ShoppingBasket,
    LayoutGrid,
    ReceiptText,
    ShieldCheck,
    Tags,
    Trash2,
    UsersRound,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    { title: 'Expenses', href: '/expenses', icon: ReceiptText },
    { title: 'Monthly bills', href: '/bills', icon: CalendarDays },
    { title: 'Shopping list', href: '/shopping', icon: ShoppingBasket },
    { title: 'Expense items', href: '/items', icon: Tags },
    { title: 'Trash', href: '/trash', icon: Trash2 },
    { title: 'Household settings', href: '/household', icon: House },
];
const page = usePage();
const { isMobile } = useSidebar();
const moduleByTitle: Record<string, string> = {
    Dashboard: 'dashboard',
    Expenses: 'expenses',
    'Expense items': 'items',
    'Monthly bills': 'bills',
    'Shopping list': 'shopping',
    Trash: 'trash',
    'Household settings': 'household',
};
const visibleNavItems = computed(() => {
    const items = page.props.hasHousehold
        ? mainNavItems.filter((item) =>
              (page.props.householdModules ?? []).includes(
                  moduleByTitle[item.title],
              ),
          )
        : mainNavItems.filter((item) => item.title === 'Household settings');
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
</script>

<template>
    <Sidebar v-if="!isMobile" collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link
                            :href="
                                (page.props.householdModules ?? []).includes(
                                    'dashboard',
                                )
                                    ? dashboard()
                                    : (visibleNavItems[0]?.href ??
                                      '/settings/profile')
                            "
                        >
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="visibleNavItems" />
        </SidebarContent>
    </Sidebar>
    <slot />
</template>
