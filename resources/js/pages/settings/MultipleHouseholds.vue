<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import CreateAnotherHousehold from '@/components/CreateAnotherHousehold.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';

const props = defineProps<{
    enabled: boolean;
    createdHouseholdCount: number;
}>();
const form = useForm({ enabled: props.enabled });
watch(
    () => props.enabled,
    (value) => {
        form.enabled = value;
    },
);
function toggle() {
    form.enabled = !form.enabled;
    form.patch('/settings/multiple-households', {
        preserveScroll: true,
        onError: () => {
            form.enabled = props.enabled;
        },
    });
}
defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Multiple households',
                href: '/settings/multiple-households',
            },
        ],
    },
});
</script>

<template>
    <Head title="Multiple households" />
    <div class="space-y-8">
        <div class="space-y-6">
            <Heading
                variant="small"
                title="Multiple households"
                description="Choose whether you can create a second household."
            />
            <div
                class="flex items-start justify-between gap-5 rounded-lg border p-4"
            >
                <div>
                    <p id="multiple-households-label" class="font-medium">
                        Allow a second household
                    </p>
                    <p
                        id="multiple-households-description"
                        class="mt-1 text-sm text-muted-foreground"
                    >
                        Turn this on to create up to two households. Turning it
                        off does not remove existing households or affect
                        invitations.
                    </p>
                </div>
                <button
                    type="button"
                    role="switch"
                    :aria-checked="form.enabled"
                    aria-labelledby="multiple-households-label"
                    aria-describedby="multiple-households-description"
                    :disabled="form.processing"
                    :class="[
                        'relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:opacity-50',
                        form.enabled ? 'bg-emerald-700' : 'bg-muted-foreground',
                    ]"
                    @click="toggle"
                >
                    <span
                        :class="[
                            'inline-block size-5 rounded-full bg-white shadow transition-transform',
                            form.enabled ? 'translate-x-5' : 'translate-x-0.5',
                        ]"
                    />
                </button>
            </div>
            <InputError :message="form.errors.enabled" />
        </div>
        <CreateAnotherHousehold
            :created-household-count="createdHouseholdCount"
            :enabled="form.enabled"
        />
    </div>
</template>
