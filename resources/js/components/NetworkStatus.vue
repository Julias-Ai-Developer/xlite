<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { onMounted, onUnmounted, ref } from 'vue';

const offline = ref(false);
const connectionFailed = ref(false);
let removeNetworkListener: (() => void) | undefined;
let removeSuccessListener: (() => void) | undefined;
function markDisconnected() {
    connectionFailed.value = true;
    document.documentElement.dataset.offlineShell = 'true';
}
function markConnected() {
    connectionFailed.value = false;
    delete document.documentElement.dataset.offlineShell;
}
function updateStatus() {
    offline.value = !navigator.onLine;
    if (!offline.value) connectionFailed.value = false;
}
onMounted(() => {
    updateStatus();
    window.addEventListener('online', updateStatus);
    window.addEventListener('offline', updateStatus);
    window.addEventListener('xlite-connection-failed', markDisconnected);
    window.addEventListener('xlite-connection-restored', markConnected);
    removeNetworkListener = router.on('networkError', () => {
        markDisconnected();
        window.dispatchEvent(new Event('xlite-connection-failed'));
    });
    removeSuccessListener = router.on('success', () => {
        connectionFailed.value = false;
    });
});
onUnmounted(() => {
    window.removeEventListener('online', updateStatus);
    window.removeEventListener('offline', updateStatus);
    window.removeEventListener('xlite-connection-failed', markDisconnected);
    window.removeEventListener('xlite-connection-restored', markConnected);
    removeNetworkListener?.();
    removeSuccessListener?.();
});
</script>

<template>
    <div
        v-if="offline || connectionFailed"
        role="status"
        class="relative z-[100] bg-amber-100 px-4 py-3 text-center text-sm font-medium text-amber-950 shadow"
    >
        XLite can’t connect. Expenses can be saved on this device and will sync
        when you reconnect. If a submission was interrupted, check the history
        before trying it again.
    </div>
</template>
