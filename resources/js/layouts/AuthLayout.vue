<script setup lang="ts">
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';
import NetworkStatus from '@/components/NetworkStatus.vue';

const {
    title = '',
    description = '',
    branded = false,
} = defineProps<{
    title?: string;
    description?: string;
    branded?: boolean;
}>();
</script>

<template>
    <NetworkStatus />
    <AuthLayout :title="title" :description="description" :branded="branded">
        <slot />
    </AuthLayout>
</template>
