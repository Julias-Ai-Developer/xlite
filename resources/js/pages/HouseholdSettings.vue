<script setup lang="ts">
import { Head, useForm, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import InputError from '@/components/InputError.vue';
import { House } from '@lucide/vue';

type Household = {
    id: number;
    name: string;
    currency: string;
    pivot: { role: string };
};
type Member = { id: number; name: string; pivot: { role: string } };
type Invitation = { id: number; expires_at: string };
const props = defineProps<{
    households: Household[];
    createdHouseholdCount: number;
    currentHousehold: Household | null;
    members: Member[];
    invitations: Invitation[];
    invitationLink: string | null;
    permissionOptions: Record<string, string>;
    moduleOptions: Record<string, string>;
    memberPermissions: Record<string, string[]>;
    memberModules: Record<string, string[]>;
}>();
const form = useForm({ name: '' });
const inviteForm = useForm({});
const permissionMember = ref<Member | null>(null);
const permissionForm = useForm<{ permissions: string[]; modules: string[] }>({
    permissions: [],
    modules: [],
});
const actionModules: Record<string, string> = {
    expense_create: 'expenses',
    expense_edit: 'expenses',
    expense_trash: 'expenses',
    expense_restore: 'trash',
    item_create: 'items',
    item_edit: 'items',
    item_delete: 'items',
};
function editPermissions(member: Member) {
    permissionMember.value = member;
    permissionForm.permissions = [
        ...(props.memberPermissions[String(member.id)] ?? []),
    ];
    permissionForm.modules = [
        ...(props.memberModules[String(member.id)] ?? []),
    ];
    permissionForm.clearErrors();
}
function savePermissions() {
    if (!props.currentHousehold || !permissionMember.value) return;
    permissionForm.put(
        `/households/${props.currentHousehold.id}/members/${permissionMember.value.id}/permissions`,
        {
            preserveScroll: true,
            onSuccess: () => {
                permissionMember.value = null;
            },
        },
    );
}
const transferForm = useForm({ user_id: '', confirmed: false });
function generateInvitation() {
    if (props.currentHousehold)
        inviteForm.post(`/households/${props.currentHousehold.id}/invitations`);
}
function revokeInvitation(id: number) {
    if (props.currentHousehold)
        router.delete(
            `/households/${props.currentHousehold.id}/invitations/${id}`,
        );
}
function transferOwnership() {
    if (props.currentHousehold && transferForm.confirmed)
        transferForm.post(`/households/${props.currentHousehold.id}/transfer`, {
            onSuccess: () => transferForm.reset(),
        });
}
function createHousehold() {
    form.post('/households', { onSuccess: () => form.reset() });
}
function selectHousehold(event: Event) {
    const id = (event.target as HTMLSelectElement).value;
    if (id && Number(id) !== props.currentHousehold?.id)
        router.post(`/households/${id}/select`, { return_to: 'settings' });
}

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Household settings', href: '/household' }],
    },
});
</script>

<template>
    <Head title="Household settings" />

    <main class="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
        <div class="max-w-2xl">
            <p
                class="text-sm font-semibold tracking-wide text-emerald-700 uppercase dark:text-emerald-400"
            >
                Your shared space
            </p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight sm:text-4xl">
                Household settings
            </h1>
            <p class="mt-3 text-base leading-7 text-muted-foreground">
                Manage your households, members and invitations.
            </p>
        </div>

        <section
            aria-labelledby="household-heading"
            class="mt-10 rounded-2xl border bg-card p-6 sm:p-8"
        >
            <div
                class="flex size-12 items-center justify-center rounded-xl bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300"
            >
                <House class="size-6" aria-hidden="true" />
            </div>
            <h2 id="household-heading" class="mt-5 text-xl font-semibold">
                {{
                    currentHousehold
                        ? 'Your household'
                        : 'Create your first household'
                }}
            </h2>
            <div v-if="currentHousehold" class="mt-4 max-w-sm">
                <label for="household" class="text-sm font-medium"
                    >Current household</label
                >
                <select
                    id="household"
                    :value="currentHousehold.id"
                    class="mt-2 w-full rounded-md border bg-background px-3 py-2"
                    @change="selectHousehold"
                >
                    <option
                        v-for="household in households"
                        :key="household.id"
                        :value="household.id"
                    >
                        {{ household.name }}
                    </option>
                </select>
                <p class="mt-2 text-sm text-muted-foreground">
                    Currency: {{ currentHousehold.currency }}.
                </p>
            </div>
            <form
                v-if="!currentHousehold && createdHouseholdCount < 2"
                class="mt-5 max-w-sm"
                @submit.prevent="createHousehold"
            >
                <label for="household-name" class="text-sm font-medium">{{
                    currentHousehold
                        ? 'Create another household'
                        : 'Household name'
                }}</label>
                <input
                    id="household-name"
                    v-model="form.name"
                    required
                    maxlength="255"
                    class="mt-2 w-full rounded-md border bg-background px-3 py-2"
                    placeholder="e.g. Our family"
                />
                <InputError :message="form.errors.name" class="mt-2" />
                <p class="mt-2 text-sm text-muted-foreground">
                    New households currently use UGX.
                </p>
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="mt-4 rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-700 disabled:opacity-50"
                >
                    Create household
                </button>
            </form>
            <p
                v-if="!currentHousehold && createdHouseholdCount >= 2"
                class="mt-5 text-sm text-muted-foreground"
            >
                You have created the maximum of two households. You can still
                join another household by invitation.
            </p>
        </section>

        <section
            v-if="currentHousehold"
            aria-labelledby="members-heading"
            class="mt-6 rounded-2xl border bg-card p-6 sm:p-8"
        >
            <h2 id="members-heading" class="text-xl font-semibold">
                Household members
            </h2>
            <ul class="mt-4 divide-y rounded-lg border">
                <li
                    v-for="member in members"
                    :key="member.id"
                    class="flex items-center justify-between gap-4 px-4 py-3 text-sm"
                >
                    <div>
                        <span class="font-medium">{{ member.name }}</span
                        ><span class="ml-2 text-muted-foreground">{{
                            member.pivot.role === 'owner' ? 'Owner' : 'Member'
                        }}</span>
                    </div>
                    <Button
                        v-if="
                            currentHousehold.pivot.role === 'owner' &&
                            member.pivot.role === 'member'
                        "
                        type="button"
                        variant="outline"
                        size="sm"
                        :aria-label="`Manage permissions for ${member.name}`"
                        @click="editPermissions(member)"
                        >Permissions</Button
                    >
                </li>
            </ul>
            <div
                v-if="currentHousehold.pivot.role === 'owner'"
                class="mt-8 space-y-7"
            >
                <div>
                    <h3 class="font-semibold">Invite a member</h3>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Links expire after seven days and can be used once. Copy
                        the link when it appears; it won't be shown again.
                    </p>
                    <button
                        type="button"
                        :disabled="inviteForm.processing"
                        class="mt-3 rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white disabled:opacity-50"
                        @click="generateInvitation"
                    >
                        Generate invitation link
                    </button>
                    <div v-if="invitationLink" class="mt-4">
                        <label for="invitation-link" class="text-sm font-medium"
                            >Invitation link</label
                        ><input
                            id="invitation-link"
                            :value="invitationLink"
                            readonly
                            class="mt-2 w-full rounded-md border bg-background px-3 py-2 text-sm"
                            @focus="
                                ($event.target as HTMLInputElement).select()
                            "
                        />
                    </div>
                    <ul
                        v-if="invitations.length"
                        class="mt-4 space-y-2 text-sm"
                    >
                        <li
                            v-for="invitation in invitations"
                            :key="invitation.id"
                            class="flex flex-wrap items-center gap-3"
                        >
                            <span
                                >Expires
                                {{
                                    new Date(
                                        invitation.expires_at,
                                    ).toLocaleString()
                                }}</span
                            ><button
                                type="button"
                                class="text-destructive underline"
                                @click="revokeInvitation(invitation.id)"
                            >
                                Revoke<span class="sr-only">
                                    invitation expiring
                                    {{
                                        new Date(
                                            invitation.expires_at,
                                        ).toLocaleString()
                                    }}</span
                                >
                            </button>
                        </li>
                    </ul>
                </div>
                <form
                    v-if="
                        members.some((member) => member.pivot.role === 'member')
                    "
                    @submit.prevent="transferOwnership"
                >
                    <h3 class="font-semibold">Transfer ownership</h3>
                    <p class="mt-1 text-sm text-muted-foreground">
                        The new owner will manage members and invitations. You
                        will remain a member.
                    </p>
                    <label
                        for="new-owner"
                        class="mt-3 block text-sm font-medium"
                        >New owner</label
                    >
                    <select
                        id="new-owner"
                        v-model="transferForm.user_id"
                        required
                        class="mt-2 w-full max-w-sm rounded-md border bg-background px-3 py-2"
                    >
                        <option value="" disabled>Choose a member</option>
                        <option
                            v-for="member in members.filter(
                                (member) => member.pivot.role === 'member',
                            )"
                            :key="member.id"
                            :value="String(member.id)"
                        >
                            {{ member.name }}
                        </option>
                    </select>
                    <InputError
                        :message="transferForm.errors.user_id"
                        class="mt-2"
                    />
                    <label class="mt-4 flex items-center gap-2 text-sm"
                        ><input
                            v-model="transferForm.confirmed"
                            type="checkbox"
                            required
                        />
                        I understand I will no longer be the owner.</label
                    >
                    <button
                        type="submit"
                        :disabled="transferForm.processing"
                        class="mt-4 rounded-md border px-4 py-2 text-sm font-medium disabled:opacity-50"
                    >
                        Transfer ownership
                    </button>
                </form>
            </div>
        </section>
        <Dialog
            :open="permissionMember !== null"
            @update:open="
                (open) => {
                    if (!open) permissionMember = null;
                }
            "
        >
            <DialogContent class="max-h-[85dvh] overflow-y-auto"
                ><DialogHeader
                    ><DialogTitle>Member permissions</DialogTitle
                    ><DialogDescription
                        >Choose what {{ permissionMember?.name }} can do in this
                        household, including which modules they can
                        open.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-5" @submit.prevent="savePermissions">
                    <fieldset class="space-y-3">
                        <legend class="mb-2 font-semibold">
                            Visible modules
                        </legend>
                        <label
                            v-for="(label, key) in moduleOptions"
                            :key="key"
                            class="flex items-center gap-3 text-sm"
                            ><input
                                v-model="permissionForm.modules"
                                type="checkbox"
                                :value="key"
                                class="size-4 accent-emerald-700"
                            />{{ label }}</label
                        >
                    </fieldset>
                    <InputError :message="permissionForm.errors.modules" />
                    <fieldset class="space-y-3">
                        <legend class="mb-2 font-semibold">
                            Allowed actions
                        </legend>
                        <p class="text-xs text-muted-foreground">
                            Actions require access to their module.
                        </p>
                        <label
                            v-for="(label, key) in permissionOptions"
                            :key="key"
                            class="flex items-center gap-3 text-sm"
                            ><input
                                v-model="permissionForm.permissions"
                                type="checkbox"
                                :value="key"
                                :disabled="
                                    !permissionForm.modules.includes(
                                        actionModules[key],
                                    )
                                "
                                class="size-4 accent-emerald-700"
                            />{{ label }}</label
                        >
                    </fieldset>
                    <InputError :message="permissionForm.errors.permissions" />
                    <div class="flex justify-end gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            @click="permissionMember = null"
                            >Cancel</Button
                        ><Button
                            type="submit"
                            :disabled="permissionForm.processing"
                            >Save permissions</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>
