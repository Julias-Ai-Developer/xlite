<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { RefreshCw } from '@lucide/vue';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';

const page = usePage();
const syncing = ref(false);
const online = ref(navigator.onLine);
const connectionFailed = ref(
    document.documentElement.dataset.offlineShell === 'true',
);
const pending = ref(0);
const needsAttention = ref(false);

function updatePending() {
    let count = 0;
    let errors = false;
    try {
        const context = JSON.parse(
            localStorage.getItem('xlite-offline-context') ?? 'null',
        );
        for (let index = 0; index < localStorage.length; index++) {
            const key = localStorage.key(index);
            if (!key?.startsWith('xlite-offline-entry:')) continue;
            try {
                const entry = JSON.parse(localStorage.getItem(key) ?? 'null');
                const currentScope =
                    entry?.household_id === page.props.activeHouseholdId
                        ? page.props.householdAllowedItemIds
                        : context?.item_access?.[String(entry?.household_id)];
                if (
                    entry?.user_id === page.props.auth.user?.id &&
                    (currentScope === null ||
                        (Array.isArray(currentScope) &&
                            currentScope.includes(entry.expense_item_id)))
                ) {
                    count++;
                    errors ||= Boolean(entry.error);
                }
            } catch {
                /* Leave unreadable entries untouched. */
            }
        }
        pending.value = count;
        needsAttention.value = errors;
    } catch {
        pending.value = 0;
        needsAttention.value = false;
    }
}
function updateOnline() {
    online.value = navigator.onLine;
}
function markDisconnected() {
    connectionFailed.value = true;
}
function markConnected() {
    connectionFailed.value = false;
}
function startSync() {
    syncing.value = true;
}
function finishSync() {
    syncing.value = false;
    updatePending();
}
function requestSync() {
    window.dispatchEvent(new Event('xlite-sync-request'));
}
const label = computed(() => {
    if (syncing.value) return 'Syncing…';
    if (!online.value || connectionFailed.value)
        return pending.value ? `Offline · ${pending.value} pending` : 'Offline';
    if (needsAttention.value) return 'Sync needs attention';
    if (pending.value) return `${pending.value} pending`;
    return 'Sync';
});
watch(() => page.props.auth.user?.id, updatePending);
onMounted(() => {
    updatePending();
    window.addEventListener('storage', updatePending);
    window.addEventListener('xlite-offline-updated', updatePending);
    window.addEventListener('online', updateOnline);
    window.addEventListener('offline', updateOnline);
    window.addEventListener('xlite-connection-failed', markDisconnected);
    window.addEventListener('xlite-connection-restored', markConnected);
    window.addEventListener('xlite-sync-start', startSync);
    window.addEventListener('xlite-sync-end', finishSync);
});
onUnmounted(() => {
    window.removeEventListener('storage', updatePending);
    window.removeEventListener('xlite-offline-updated', updatePending);
    window.removeEventListener('online', updateOnline);
    window.removeEventListener('offline', updateOnline);
    window.removeEventListener('xlite-connection-failed', markDisconnected);
    window.removeEventListener('xlite-connection-restored', markConnected);
    window.removeEventListener('xlite-sync-start', startSync);
    window.removeEventListener('xlite-sync-end', finishSync);
});
</script>

<template>
    <button
        type="button"
        :disabled="!online || syncing"
        :title="online ? 'Sync pending expenses' : 'Reconnect to sync'"
        :aria-label="label"
        class="inline-flex max-w-36 min-w-0 items-center gap-2 rounded-md border px-3 py-2 text-sm font-medium text-muted-foreground hover:bg-accent hover:text-foreground disabled:cursor-not-allowed disabled:opacity-70 sm:max-w-none"
        @click="requestSync"
    >
        <RefreshCw
            class="size-4 shrink-0"
            :class="{ 'animate-spin': syncing }"
            aria-hidden="true"
        />
        <span class="truncate" aria-live="polite">{{ label }}</span>
    </button>
</template>
