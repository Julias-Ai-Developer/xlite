<script setup lang="ts">
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import NetworkStatus from '@/components/NetworkStatus.vue';
import type { BreadcrumbItem } from '@/types';

const { breadcrumbs = [] } = defineProps<{
    breadcrumbs?: BreadcrumbItem[];
}>();
</script>

<template>
    <NetworkStatus />
    <AppLayout :breadcrumbs="breadcrumbs">
        <slot />
    </AppLayout>
</template>
