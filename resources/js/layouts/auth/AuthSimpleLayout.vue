<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import XliteLogo from '@/components/XliteLogo.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
    branded?: boolean;
}>();
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10"
        :class="
            branded
                ? 'auth-branded bg-[#f3f6ed] text-[#193d31]'
                : 'bg-background'
        "
    >
        <Link
            v-if="branded"
            :href="home()"
            class="flex items-center gap-2.5 font-medium"
            aria-label="Xlite home"
        >
            <XliteLogo class="w-44" />
        </Link>
        <div
            class="w-full"
            :class="
                branded
                    ? 'max-w-md rounded-xl border border-[#d6e5d6] bg-white/80 px-7 py-7 shadow-[0_8px_24px_rgba(53,93,64,0.10)] backdrop-blur-xl sm:px-10 sm:py-8'
                    : 'max-w-sm'
            "
        >
            <div class="flex flex-col" :class="branded ? 'gap-6' : 'gap-8'">
                <div class="flex flex-col items-center gap-4">
                    <Link
                        v-if="!branded"
                        :href="home()"
                        class="flex items-center gap-2.5 font-medium"
                        :aria-label="title"
                    >
                        <XliteLogo class="w-36 rounded bg-white/90" />
                    </Link>
                    <div class="space-y-2 text-center">
                        <h1
                            :class="
                                branded
                                    ? 'text-2xl font-semibold text-[#205d45]'
                                    : 'text-xl font-medium'
                            "
                        >
                            {{ title }}
                        </h1>
                        <p class="text-center text-sm text-muted-foreground">
                            {{ description }}
                        </p>
                    </div>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>

<style scoped>
.auth-branded {
    --foreground: #193d31;
    --muted-foreground: #61796c;
    --input: #c9dbcc;
    --ring: #81a66f;
    background-image:
        radial-gradient(
            ellipse at 78% 12%,
            rgba(201, 228, 180, 0.7),
            transparent 48%
        ),
        radial-gradient(
            ellipse at 20% 65%,
            rgba(226, 237, 218, 0.85),
            transparent 50%
        );
}
</style>
