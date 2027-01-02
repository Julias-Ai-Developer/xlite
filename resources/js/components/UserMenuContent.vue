<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { LogOut, Settings, ShieldCheck } from '@lucide/vue';
import { onMounted, onUnmounted, ref } from 'vue';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { User } from '@/types';

type Props = {
    user: User;
};

const offline = ref(
    !navigator.onLine ||
        document.documentElement.dataset.offlineShell === 'true',
);
function updateConnectivity() {
    offline.value =
        !navigator.onLine ||
        document.documentElement.dataset.offlineShell === 'true';
}
onMounted(() => {
    window.addEventListener('online', updateConnectivity);
    window.addEventListener('offline', updateConnectivity);
    window.addEventListener('xlite-connection-failed', updateConnectivity);
    window.addEventListener('xlite-connection-restored', updateConnectivity);
});
onUnmounted(() => {
    window.removeEventListener('online', updateConnectivity);
    window.removeEventListener('offline', updateConnectivity);
    window.removeEventListener('xlite-connection-failed', updateConnectivity);
    window.removeEventListener('xlite-connection-restored', updateConnectivity);
});

const handleLogout = () => {
    localStorage.removeItem('xlite-offline-context');
    localStorage.removeItem('xlite-offline-page');
    router.flushAll();
};

defineProps<Props>();
</script>

<template>
    <DropdownMenuLabel class="p-0 font-normal">
        <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
            <UserInfo :user="user" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <DropdownMenuGroup>
        <DropdownMenuItem v-if="!offline" :as-child="true">
            <Link class="block w-full cursor-pointer" :href="edit()" prefetch>
                <Settings class="mr-2 h-4 w-4" />
                Profile settings
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-else disabled
            ><Settings class="mr-2 h-4 w-4" />Profile settings</DropdownMenuItem
        >
        <DropdownMenuItem v-if="!offline" :as-child="true">
            <Link class="block w-full cursor-pointer" :href="editSecurity()"
                ><ShieldCheck class="mr-2 h-4 w-4" />Security</Link
            >
        </DropdownMenuItem>
        <DropdownMenuItem v-else disabled
            ><ShieldCheck class="mr-2 h-4 w-4" />Security</DropdownMenuItem
        >
    </DropdownMenuGroup>
    <DropdownMenuSeparator />
    <DropdownMenuItem v-if="!offline" :as-child="true">
        <Link
            class="block w-full cursor-pointer"
            :href="logout()"
            @click="handleLogout"
            as="button"
            data-test="logout-button"
        >
            <LogOut class="mr-2 h-4 w-4" />
            Log out
        </Link>
    </DropdownMenuItem>
    <DropdownMenuItem v-else disabled
        ><LogOut class="mr-2 h-4 w-4" />Log out</DropdownMenuItem
    >
    <p v-if="offline" class="px-2 py-2 text-xs text-muted-foreground">
        Reconnect to manage your account or log out.
    </p>
</template>
