<script setup lang="ts">
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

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
    <AuthLayout :title="title" :description="description" :branded="branded">
        <slot />
    </AuthLayout>
</template>
