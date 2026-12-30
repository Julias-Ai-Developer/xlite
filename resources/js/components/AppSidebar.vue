<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    House,
    LayoutGrid,
    ReceiptText,
    ShieldCheck,
    Tags,
    Trash2,
} from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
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
    { title: 'Expense items', href: '/items', icon: Tags },
    { title: 'Trash', href: '/trash', icon: Trash2 },
    { title: 'Household settings', href: '/household', icon: House },
];
const page = usePage();
const visibleNavItems = computed(() => {
    const items = page.props.hasHousehold
        ? [...mainNavItems]
        : mainNavItems.filter((item) => item.title === 'Household settings');
    if (page.props.auth.user?.is_system_admin)
        items.push({
            title: 'Registered households',
            href: '/admin/households',
            icon: ShieldCheck,
        });
    return items;
});
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="visibleNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
