<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

defineProps<{ createdHouseholdCount: number; enabled: boolean }>();
const page = usePage();
const open = ref(false);
const form = useForm({
    name: '',
    return_to: 'multiple',
});
function close() {
    open.value = false;
    form.reset('name');
    form.clearErrors();
}
function create() {
    form.post('/households', { onSuccess: close });
}
</script>

<template>
    <section class="space-y-4" aria-labelledby="household-settings-heading">
        <Heading
            id="household-settings-heading"
            variant="small"
            title="Households"
            description="Create and manage your households"
        />
        <p
            v-if="!page.props.hasHousehold"
            class="text-sm text-muted-foreground"
        >
            Start by
            <Link href="/household" class="underline"
                >creating or joining a household</Link
            >.
        </p>
        <template v-else>
            <p class="text-sm text-muted-foreground">
                You can create up to two households. Households you join by
                invitation do not count toward this limit.
            </p>
            <Button
                v-if="
                    createdHouseholdCount < 2 &&
                    (enabled || createdHouseholdCount === 0)
                "
                type="button"
                variant="outline"
                @click="open = true"
                >{{
                    createdHouseholdCount === 0
                        ? 'Create a household'
                        : 'Create another household'
                }}</Button
            >
            <p
                v-else-if="createdHouseholdCount >= 2"
                class="text-sm text-muted-foreground"
            >
                You have created the maximum of two households.
            </p>
            <p v-else class="text-sm text-muted-foreground">
                Turn on multiple households to create a second household.
            </p>
        </template>
        <Dialog
            v-model:open="open"
            @update:open="
                (value) => {
                    if (!value) close();
                }
            "
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle>Create another household</DialogTitle
                    ><DialogDescription
                        >Give your new household a name. New households
                        currently use UGX.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="create">
                    <div>
                        <label
                            for="additional-household-name"
                            class="text-sm font-medium"
                            >Household name</label
                        ><input
                            id="additional-household-name"
                            v-model="form.name"
                            required
                            maxlength="255"
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                            placeholder="e.g. Our family"
                        /><InputError :message="form.errors.name" />
                    </div>
                    <div class="flex justify-end gap-3">
                        <Button type="button" variant="outline" @click="close"
                            >Cancel</Button
                        ><Button :disabled="form.processing"
                            >Create household</Button
                        >
                    </div>
                </form></DialogContent
            ></Dialog
        >
    </section>
</template>
