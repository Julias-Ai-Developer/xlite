<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, Tags, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import InputError from '@/components/InputError.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Item = { id: number; name: string; default_type: string };
const props = defineProps<{
    household: { id: number; name: string } | null;
    items: Item[];
}>();
const page = usePage();
const form = useForm({
    name: '',
    default_type: 'occasional',
    household_id: props.household?.id ?? 0,
});

const isOpen = ref(false);
const editing = ref<number | null>(null);
const target = ref<Item | null>(null);
const deleteForm = useForm({ item: '' });
function close() {
    isOpen.value = false;
    editing.value = null;
    form.reset();
    form.clearErrors();
}
function add() {
    close();
    form.household_id = props.household?.id ?? 0;
    isOpen.value = true;
}
function edit(item: Item) {
    editing.value = item.id;
    form.name = item.name;
    form.default_type = item.default_type;
    form.clearErrors();
    isOpen.value = true;
}
function save() {
    if (editing.value !== null)
        form.put(`/items/${editing.value}`, { onSuccess: close });
    else form.post('/items', { onSuccess: close });
}
function closeDelete() {
    target.value = null;
    deleteForm.clearErrors();
}
function remove() {
    if (target.value)
        deleteForm.delete(`/items/${target.value.id}`, {
            preserveScroll: true,
            onSuccess: closeDelete,
        });
}
</script>
<template>
    <Head title="Expense items" />
    <main class="w-full space-y-7 px-4 py-8 sm:px-6 lg:px-8">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p
                    class="text-sm font-semibold tracking-wide text-emerald-700 uppercase dark:text-emerald-400"
                >
                    {{ household?.name ?? 'Your household' }}
                </p>
                <h1 class="mt-2 text-3xl font-semibold tracking-tight">
                    Expense items
                </h1>
                <p class="mt-2 text-muted-foreground">
                    Manage items you use when recording expenses.
                </p>
            </div>
            <Button
                v-if="
                    page.props.householdAllowedItemIds === null &&
                    page.props.householdPermissions.includes('item_create')
                "
                :disabled="!household"
                @click="add"
                ><Plus aria-hidden="true" /> Add item</Button
            >
        </header>
        <div v-if="!household" class="rounded-xl border bg-card p-6">
            <p>Create a household before adding expense items.</p>
            <Link
                href="/household"
                class="mt-3 inline-block text-emerald-700 underline dark:text-emerald-400"
                >Set up household</Link
            >
        </div>
        <section
            v-else
            aria-labelledby="item-list"
            class="rounded-2xl border bg-card p-6"
        >
            <h2 id="item-list" class="text-xl font-semibold">
                Your expense items
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                Renaming an item updates its linked expenses. Items in use,
                including in Trash, cannot be deleted.
            </p>
            <div
                v-if="!items.length"
                class="mt-5 rounded-xl bg-muted p-7 text-center"
            >
                <Tags
                    class="mx-auto size-6 text-muted-foreground"
                    aria-hidden="true"
                />
                <p class="mt-3 font-medium">No expense items yet</p>
                <p class="mt-1 text-sm text-muted-foreground">
                    Add an item to start recording expenses.
                </p>
            </div>
            <ul v-else class="mt-4 divide-y">
                <li
                    v-for="item in items"
                    :key="item.id"
                    class="flex flex-wrap items-center justify-between gap-3 py-4"
                >
                    <span class="font-medium break-all"
                        >{{ item.name }}
                        <small class="ml-2 text-muted-foreground capitalize">{{
                            item.default_type
                        }}</small></span
                    >
                    <div class="flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="icon-sm"
                            :aria-label="`Rename ${item.name}`"
                            v-if="
                                page.props.householdPermissions.includes(
                                    'item_edit',
                                )
                            "
                            title="Rename item"
                            @click="edit(item)"
                            ><Pencil aria-hidden="true" /></Button
                        ><Button
                            type="button"
                            variant="outline"
                            size="icon-sm"
                            class="text-destructive hover:text-destructive"
                            :aria-label="`Delete ${item.name}`"
                            v-if="
                                page.props.householdPermissions.includes(
                                    'item_delete',
                                )
                            "
                            title="Delete item"
                            @click="target = item"
                            ><Trash2 aria-hidden="true"
                        /></Button>
                    </div>
                </li>
            </ul>
        </section>
        <Dialog
            v-model:open="isOpen"
            @update:open="
                (open) => {
                    if (!open) close();
                }
            "
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle>{{
                        editing !== null
                            ? 'Rename expense item'
                            : 'Add expense item'
                    }}</DialogTitle
                    ><DialogDescription>{{
                        editing !== null
                            ? 'Renaming updates this item on its existing expenses, including in Trash.'
                            : 'Choose a name your household will recognize.'
                    }}</DialogDescription></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="save">
                    <div>
                        <label for="item-name" class="text-sm font-medium"
                            >Item name</label
                        ><input
                            id="item-name"
                            v-model="form.name"
                            required
                            maxlength="255"
                            placeholder="e.g. Electricity"
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        /><InputError
                            :message="
                                form.errors.name || form.errors.household_id
                            "
                        />
                    </div>
                    <div>
                        <label for="item-type" class="text-sm font-medium"
                            >Default type</label
                        ><select
                            id="item-type"
                            v-model="form.default_type"
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        >
                            <option value="occasional">Occasional</option>
                            <option
                                v-if="
                                    page.props.isHouseholdOwner ||
                                    form.default_type === 'monthly'
                                "
                                value="monthly"
                            >
                                Monthly
                            </option>
                            <option value="unspecified">Not specified</option>
                        </select>
                        <InputError :message="form.errors.default_type" />
                    </div>
                    <div class="flex justify-end gap-3">
                        <Button type="button" variant="outline" @click="close"
                            >Cancel</Button
                        ><Button :disabled="form.processing">{{
                            editing !== null ? 'Save changes' : 'Add item'
                        }}</Button>
                    </div>
                </form></DialogContent
            ></Dialog
        >
        <Dialog
            :open="target !== null"
            @update:open="
                (open) => {
                    if (!open) closeDelete();
                }
            "
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle>Delete expense item?</DialogTitle
                    ><DialogDescription
                        >Delete {{ target?.name }}? Items used by active or
                        trashed expenses cannot be deleted.</DialogDescription
                    ></DialogHeader
                ><InputError :message="deleteForm.errors.item" />
                <div class="flex justify-end gap-3">
                    <Button type="button" variant="outline" @click="closeDelete"
                        >Cancel</Button
                    ><Button
                        type="button"
                        variant="destructive"
                        :disabled="deleteForm.processing"
                        @click="remove"
                        >Delete item</Button
                    >
                </div></DialogContent
            ></Dialog
        >
    </main>
</template>
