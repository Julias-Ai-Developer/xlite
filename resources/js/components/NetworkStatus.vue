<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref } from 'vue';

const offline = ref(false);
const connectionFailed = ref(false);
let removeNetworkListener: (() => void) | undefined;
let removeSuccessListener: (() => void) | undefined;
function updateStatus() {
    offline.value = !navigator.onLine;
    if (!offline.value) connectionFailed.value = false;
}
onMounted(() => {
    updateStatus();
    window.addEventListener('online', updateStatus);
    window.addEventListener('offline', updateStatus);
    removeNetworkListener = router.on('networkError', () => {
        connectionFailed.value = true;
    });
    removeSuccessListener = router.on('success', () => {
        connectionFailed.value = false;
    });
});
onUnmounted(() => {
    window.removeEventListener('online', updateStatus);
    window.removeEventListener('offline', updateStatus);
    removeNetworkListener?.();
    removeSuccessListener?.();
});
</script>

<template>
    <div
        v-if="offline || connectionFailed"
        role="status"
        class="fixed inset-x-0 top-0 z-[100] bg-amber-100 px-4 py-3 text-center text-sm font-medium text-amber-950 shadow"
    >
        XLite can’t connect.
        <a href="/offline.html" class="underline">Record an offline expense</a>
        or reconnect to continue.
    </div>
</template>
