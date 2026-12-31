<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';

const offline = ref(false);
function updateStatus() {
    offline.value = !navigator.onLine;
}
onMounted(() => {
    updateStatus();
    window.addEventListener('online', updateStatus);
    window.addEventListener('offline', updateStatus);
});
onUnmounted(() => {
    window.removeEventListener('online', updateStatus);
    window.removeEventListener('offline', updateStatus);
});
</script>

<template>
    <div
        v-if="offline"
        role="status"
        class="fixed inset-x-0 top-0 z-[100] bg-amber-100 px-4 py-3 text-center text-sm font-medium text-amber-950 shadow"
    >
        You’re offline. Reconnect to use XLite and record expenses.
    </div>
</template>
