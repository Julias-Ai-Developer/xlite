<script setup lang="ts">
import { formatDateTime } from '@/lib/date';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import InputError from '@/components/InputError.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

type Role = {
    id: number;
    name: string;
    modules: string[];
    permissions: string[];
};
type Member = {
    id: number;
    name: string;
    email: string;
    pivot: {
        role: string;
        household_role_id: number | null;
        allowed_item_ids: string | null;
        modules: string | null;
        permissions: string | null;
    };
};
const props = defineProps<{
    household: { id: number; name: string };
    members: Member[];
    roles: Role[];
    items: { id: number; name: string }[];
    invitations: { id: number; expires_at: string }[];
    invitationLink: string | null;
    moduleOptions: Record<string, string>;
    permissionOptions: Record<string, string>;
}>();
const tab = ref<'people' | 'roles' | 'invitations'>('people');
const roleDialog = ref(false);
const editingRole = ref<Role | null>(null);
const roleForm = useForm({
    name: '',
    modules: [] as string[],
    permissions: [] as string[],
});
const actionModules: Record<string, string> = {
    bill_pay: 'bills',
    shopping_manage: 'shopping',
    shopping_buy: 'shopping',
    expense_create: 'expenses',
    expense_edit: 'expenses',
    expense_trash: 'expenses',
    expense_restore: 'trash',
    item_create: 'items',
    item_edit: 'items',
    item_delete: 'items',
};
function editRole(role: Role | null) {
    editingRole.value = role;
    roleForm.name = role?.name ?? '';
    roleForm.modules = [...(role?.modules ?? [])];
    roleForm.permissions = [...(role?.permissions ?? [])];
    roleForm.clearErrors();
    roleDialog.value = true;
}
function saveRole() {
    const url = `/households/${props.household.id}/roles`;
    if (editingRole.value)
        roleForm.put(`${url}/${editingRole.value.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                roleDialog.value = false;
            },
        });
    else
        roleForm.post(url, {
            preserveScroll: true,
            onSuccess: () => {
                roleDialog.value = false;
            },
        });
}
const removeMemberTarget = ref<Member | null>(null);
const removeMemberForm = useForm({});
function removeMember() {
    if (removeMemberTarget.value)
        removeMemberForm.delete(
            `/households/${props.household.id}/people/${removeMemberTarget.value.id}`,
            {
                preserveScroll: true,
                onSuccess: () => (removeMemberTarget.value = null),
            },
        );
}
const deleteTarget = ref<Role | null>(null);
const deleteForm = useForm<{ role?: string }>({});
function deleteRole() {
    if (!deleteTarget.value) return;
    deleteForm.delete(
        `/households/${props.household.id}/roles/${deleteTarget.value.id}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                deleteTarget.value = null;
            },
        },
    );
}
const memberTarget = ref<Member | null>(null);
const memberForm = useForm<{
    household_role_id: number | null;
    allowed_item_ids: number[] | null;
}>({ household_role_id: null, allowed_item_ids: null });
const memberRestricted = ref(false);
const selectedAccess = computed(() => {
    const role = props.roles.find(
        (item) => item.id === memberForm.household_role_id,
    );
    const modules = role?.modules ?? [];
    const actions = role?.permissions ?? [];
    return {
        modules:
            modules
                .map((key) => props.moduleOptions[key])
                .filter(Boolean)
                .join(', ') || 'None',
        actions:
            actions
                .filter((key) => modules.includes(actionModules[key]))
                .map((key) => props.permissionOptions[key])
                .filter(Boolean)
                .join(', ') || 'None',
    };
});
function parsedItems(value: string | null): number[] | null {
    if (value === null) return null;
    try {
        const ids: unknown = JSON.parse(value);
        return Array.isArray(ids)
            ? ids.filter((id): id is number => Number.isInteger(id))
            : [];
    } catch {
        return [];
    }
}
function editMember(member: Member) {
    memberTarget.value = member;
    const allowed = parsedItems(member.pivot.allowed_item_ids);
    memberRestricted.value = allowed !== null;
    memberForm.household_role_id = member.pivot.household_role_id;
    memberForm.allowed_item_ids = allowed ?? [];
    memberForm.clearErrors();
}
function saveMember() {
    if (!memberTarget.value) return;
    memberForm.transform((data) => ({
        ...data,
        allowed_item_ids: memberRestricted.value ? data.allowed_item_ids : null,
    }));
    memberForm.put(
        `/households/${props.household.id}/people/${memberTarget.value.id}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                memberTarget.value = null;
            },
        },
    );
}
const invitationRestricted = ref(false);
const inviteForm = useForm<{
    household_role_id: number | null;
    allowed_item_ids: number[] | null;
    return_to: string;
}>({ household_role_id: null, allowed_item_ids: [], return_to: 'people' });
function invite() {
    inviteForm.transform((data) => ({
        ...data,
        allowed_item_ids: invitationRestricted.value
            ? data.allowed_item_ids
            : null,
    }));
    inviteForm.post(`/households/${props.household.id}/invitations`, {
        preserveScroll: true,
    });
}
const revokeForm = useForm({ return_to: 'people' });
function revoke(id: number) {
    revokeForm.delete(`/households/${props.household.id}/invitations/${id}`, {
        preserveScroll: true,
    });
}
const transferForm = useForm({
    user_id: '',
    confirmed: false,
    return_to: 'people',
});
function transfer() {
    if (transferForm.confirmed)
        transferForm.post(`/households/${props.household.id}/transfer`);
}
const availableMembers = computed(() =>
    props.members.filter((member) => member.pivot.role === 'member'),
);
function roleName(member: Member) {
    return (
        props.roles.find((role) => role.id === member.pivot.household_role_id)
            ?.name ?? 'Role needs assignment'
    );
}
function editMemberRole() {
    const role = props.roles.find(
        (item) => item.id === memberForm.household_role_id,
    );
    if (!role) return;
    memberTarget.value = null;
    tab.value = 'roles';
    editRole(role);
}
function assignedPeople(role: Role): string {
    return (
        props.members
            .filter(
                (member) =>
                    member.pivot.role === 'member' &&
                    member.pivot.household_role_id === role.id,
            )
            .map((member) => member.name)
            .join(', ') || 'No people assigned'
    );
}
</script>

<template>
    <Head title="People & permissions" />
    <main class="w-full space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <header>
            <p class="text-sm font-semibold text-emerald-700">
                {{ household.name }}
            </p>
            <h1 class="mt-2 text-3xl font-semibold">People & permissions</h1>
            <p class="mt-2 text-sm text-muted-foreground">
                Manage members, their roles, expense item access and
                invitations.
            </p>
            <p class="mt-2 text-xs text-muted-foreground">
                Access changes apply online immediately. Information already
                saved on an offline device cannot be recalled; cached pages
                containing newly restricted items are cleared when it
                reconnects.
            </p>
        </header>
        <div
            class="flex flex-wrap gap-2"
            aria-label="People management sections"
        >
            <Button
                v-for="section in ['people', 'roles', 'invitations'] as const"
                :key="section"
                type="button"
                :variant="tab === section ? 'default' : 'outline'"
                @click="tab = section"
                >{{
                    section === 'people'
                        ? 'People'
                        : section === 'roles'
                          ? 'Roles & permissions'
                          : 'Invitations'
                }}</Button
            >
        </div>
        <section
            v-if="tab === 'people'"
            class="space-y-5 rounded-2xl border bg-card p-5 sm:p-7"
        >
            <h2 class="text-xl font-semibold">Household members</h2>
            <ul class="divide-y rounded-lg border">
                <li
                    v-for="member in members"
                    :key="member.id"
                    class="flex flex-wrap items-center justify-between gap-3 p-4"
                >
                    <div>
                        <p class="font-medium">{{ member.name }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{
                                member.pivot.role === 'owner'
                                    ? 'Owner · Full access'
                                    : `${roleName(member)} · ${member.pivot.allowed_item_ids === null ? 'All items' : `${parsedItems(member.pivot.allowed_item_ids)?.length ?? 0} selected items`}`
                            }}
                        </p>
                    </div>
                    <div
                        v-if="member.pivot.role !== 'owner'"
                        class="flex flex-wrap gap-2"
                    >
                        <Button
                            v-if="member.pivot.role !== 'owner'"
                            type="button"
                            variant="outline"
                            @click="editMember(member)"
                            >Manage access</Button
                        ><Button
                            variant="outline"
                            class="text-destructive"
                            @click="removeMemberTarget = member"
                            >Remove</Button
                        >
                    </div>
                </li>
            </ul>
            <form
                v-if="availableMembers.length"
                class="space-y-3 border-t pt-5"
                @submit.prevent="transfer"
            >
                <h3 class="font-semibold">Transfer ownership</h3>
                <p class="text-sm text-muted-foreground">
                    The new owner gains full access and manages people and
                    invitations.
                </p>
                <select
                    v-model="transferForm.user_id"
                    required
                    class="w-full max-w-sm rounded-md border bg-background px-3 py-2"
                >
                    <option value="" disabled>Select a member</option>
                    <option
                        v-for="member in availableMembers"
                        :key="member.id"
                        :value="String(member.id)"
                    >
                        {{ member.name }}
                    </option></select
                ><label class="flex gap-2 text-sm"
                    ><input
                        v-model="transferForm.confirmed"
                        type="checkbox"
                        required
                    />I understand I will no longer be the owner.</label
                ><InputError :message="transferForm.errors.user_id" /><Button
                    variant="outline"
                    :disabled="transferForm.processing"
                    >Transfer ownership</Button
                >
            </form>
        </section>
        <section
            v-else-if="tab === 'roles'"
            class="space-y-4 rounded-2xl border bg-card p-5 sm:p-7"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold">Roles & permissions</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        A role controls modules and actions. Choose expense
                        items separately for each person.
                    </p>
                </div>
                <Button type="button" @click="editRole(null)">Add role</Button>
            </div>
            <p v-if="!roles.length" class="rounded-lg bg-muted p-4 text-sm">
                No custom roles yet. Add a role to assign it to people or
                invitations.
            </p>
            <ul v-else class="divide-y rounded-lg border">
                <li
                    v-for="role in roles"
                    :key="role.id"
                    class="flex flex-wrap items-center justify-between gap-3 p-4"
                >
                    <div>
                        <p class="font-medium">{{ role.name }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ role.modules.length }} modules ·
                            {{ role.permissions.length }} actions
                        </p>
                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ assignedPeople(role) }}
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="editRole(role)"
                            >Edit</Button
                        ><Button
                            type="button"
                            variant="outline"
                            class="text-destructive"
                            @click="deleteTarget = role"
                            >Delete</Button
                        >
                    </div>
                </li>
            </ul>
        </section>
        <section v-else class="space-y-5 rounded-2xl border bg-card p-5 sm:p-7">
            <div>
                <h2 class="text-xl font-semibold">Invite a person</h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Choose their role and items before creating a single-use
                    link. Links expire after seven days.
                </p>
            </div>
            <form class="space-y-4" @submit.prevent="invite">
                <label class="block text-sm font-medium"
                    >Role<select
                        v-model="inviteForm.household_role_id"
                        required
                        class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                    >
                        <option :value="null" disabled>Select a role</option>
                        <option
                            v-for="role in roles"
                            :key="role.id"
                            :value="role.id"
                        >
                            {{ role.name }}
                        </option>
                    </select></label
                ><InputError :message="inviteForm.errors.household_role_id" />
                <p v-if="!roles.length" class="text-sm text-muted-foreground">
                    Create a role first.
                </p>
                <fieldset class="space-y-2">
                    <legend class="font-medium">Expense item access</legend>
                    <label class="flex items-center gap-2 text-sm"
                        ><input
                            v-model="invitationRestricted"
                            type="radio"
                            :value="false"
                        />All items</label
                    ><label class="flex items-center gap-2 text-sm"
                        ><input
                            v-model="invitationRestricted"
                            type="radio"
                            :value="true"
                        />Only selected items</label
                    >
                    <div
                        v-if="invitationRestricted"
                        class="max-h-48 space-y-2 overflow-y-auto rounded-md border p-3"
                    >
                        <p
                            v-if="!items.length"
                            class="text-sm text-muted-foreground"
                        >
                            No expense items yet.
                        </p>
                        <label
                            v-for="item in items"
                            :key="item.id"
                            class="flex gap-2 text-sm"
                            ><input
                                v-model="inviteForm.allowed_item_ids"
                                type="checkbox"
                                :value="item.id"
                            />{{ item.name }}</label
                        >
                    </div>
                </fieldset>
                <InputError
                    :message="inviteForm.errors.allowed_item_ids"
                /><Button
                    :disabled="
                        inviteForm.processing || !inviteForm.household_role_id
                    "
                    >Create invitation</Button
                >
            </form>
            <div v-if="invitationLink">
                <label class="text-sm font-medium" for="invitation-link"
                    >Invitation link</label
                ><input
                    id="invitation-link"
                    :value="invitationLink"
                    readonly
                    class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                    @focus="($event.target as HTMLInputElement).select()"
                />
            </div>
            <ul v-if="invitations.length" class="divide-y rounded-lg border">
                <li
                    v-for="invitation in invitations"
                    :key="invitation.id"
                    class="flex flex-wrap items-center justify-between gap-3 p-3 text-sm"
                >
                    <span
                        >Expires
                        {{ formatDateTime(invitation.expires_at) }}</span
                    ><Button
                        type="button"
                        variant="outline"
                        :disabled="revokeForm.processing"
                        @click="revoke(invitation.id)"
                        >Revoke</Button
                    >
                </li>
            </ul>
        </section>
        <Dialog v-model:open="roleDialog"
            ><DialogContent class="max-h-[85dvh] overflow-y-auto"
                ><DialogHeader
                    ><DialogTitle>{{
                        editingRole ? 'Edit role' : 'Add role'
                    }}</DialogTitle
                    ><DialogDescription
                        >Changes apply to everyone assigned this
                        role.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="saveRole">
                    <label class="block text-sm font-medium"
                        >Role name<input
                            v-model="roleForm.name"
                            required
                            maxlength="80"
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2" /></label
                    ><InputError :message="roleForm.errors.name" />
                    <fieldset class="space-y-2">
                        <legend class="font-semibold">Visible modules</legend>
                        <label
                            v-for="(label, key) in moduleOptions"
                            :key="key"
                            class="flex gap-2 text-sm"
                            ><input
                                v-model="roleForm.modules"
                                type="checkbox"
                                :value="key"
                            />{{ label }}</label
                        >
                    </fieldset>
                    <fieldset class="space-y-2">
                        <legend class="font-semibold">Allowed actions</legend>
                        <p class="text-xs text-muted-foreground">
                            Actions require their module.
                        </p>
                        <label
                            v-for="(label, key) in permissionOptions"
                            :key="key"
                            class="flex gap-2 text-sm"
                            ><input
                                v-model="roleForm.permissions"
                                type="checkbox"
                                :value="key"
                                :disabled="
                                    !roleForm.modules.includes(
                                        actionModules[key],
                                    )
                                "
                            />{{ label }}</label
                        >
                    </fieldset>
                    <InputError
                        :message="
                            roleForm.errors.modules ||
                            roleForm.errors.permissions
                        "
                    />
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="roleDialog = false"
                            >Cancel</Button
                        ><Button :disabled="roleForm.processing"
                            >Save role</Button
                        >
                    </div>
                </form></DialogContent
            ></Dialog
        >
        <Dialog
            :open="!!removeMemberTarget"
            @update:open="
                (v) => {
                    if (!v) removeMemberTarget = null;
                }
            "
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle
                        >Remove {{ removeMemberTarget?.name }}?</DialogTitle
                    ><DialogDescription
                        >This removes their access to this household. Their
                        existing expenses remain in the
                        household.</DialogDescription
                    ></DialogHeader
                >
                <div class="flex justify-end gap-2">
                    <Button variant="outline" @click="removeMemberTarget = null"
                        >Cancel</Button
                    ><Button
                        variant="destructive"
                        :disabled="removeMemberForm.processing"
                        @click="removeMember"
                        >Remove member</Button
                    >
                </div></DialogContent
            ></Dialog
        >
        <Dialog
            :open="memberTarget !== null"
            @update:open="
                (open) => {
                    if (!open) memberTarget = null;
                }
            "
            ><DialogContent class="max-h-[85dvh] overflow-y-auto"
                ><DialogHeader
                    ><DialogTitle
                        >Access for {{ memberTarget?.name }}</DialogTitle
                    ><DialogDescription
                        >Select a role and the expense items this person may
                        access.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="saveMember">
                    <label class="block text-sm font-medium"
                        >Role<select
                            v-model="memberForm.household_role_id"
                            class="mt-1 w-full rounded-md border bg-background px-3 py-2"
                        >
                            <option :value="null" disabled>
                                Select a role
                            </option>
                            <option
                                v-for="role in roles"
                                :key="role.id"
                                :value="role.id"
                            >
                                {{ role.name }}
                            </option>
                        </select></label
                    ><InputError
                        :message="memberForm.errors.household_role_id"
                    />
                    <div class="rounded-lg bg-muted p-3 text-sm">
                        <p>
                            <strong>Modules:</strong>
                            {{ selectedAccess.modules }}
                        </p>
                        <p class="mt-1">
                            <strong>Actions:</strong>
                            {{ selectedAccess.actions }}
                        </p>
                        <Button
                            v-if="memberForm.household_role_id !== null"
                            type="button"
                            variant="outline"
                            size="sm"
                            class="mt-3"
                            @click="editMemberRole"
                            >Edit role permissions</Button
                        >
                        <p
                            v-if="memberForm.household_role_id !== null"
                            class="mt-2 text-xs text-muted-foreground"
                        >
                            Changes to this role affect everyone assigned to it.
                        </p>
                    </div>
                    <fieldset class="space-y-2">
                        <legend class="font-semibold">
                            Expense item access
                        </legend>
                        <label class="flex gap-2 text-sm"
                            ><input
                                v-model="memberRestricted"
                                type="radio"
                                :value="false"
                            />All items</label
                        ><label class="flex gap-2 text-sm"
                            ><input
                                v-model="memberRestricted"
                                type="radio"
                                :value="true"
                            />Only selected items</label
                        >
                        <div
                            v-if="memberRestricted"
                            class="max-h-48 space-y-2 overflow-y-auto rounded-md border p-3"
                        >
                            <p
                                v-if="!items.length"
                                class="text-sm text-muted-foreground"
                            >
                                No expense items yet.
                            </p>
                            <label
                                v-for="item in items"
                                :key="item.id"
                                class="flex gap-2 text-sm"
                                ><input
                                    v-model="memberForm.allowed_item_ids"
                                    type="checkbox"
                                    :value="item.id"
                                />{{ item.name }}</label
                            >
                        </div>
                    </fieldset>
                    <InputError :message="memberForm.errors.allowed_item_ids" />
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="memberTarget = null"
                            >Cancel</Button
                        ><Button
                            :disabled="
                                memberForm.processing ||
                                memberForm.household_role_id === null
                            "
                            >Save access</Button
                        >
                    </div>
                </form></DialogContent
            ></Dialog
        >
        <Dialog
            :open="deleteTarget !== null"
            @update:open="
                (open) => {
                    if (!open) {
                        deleteTarget = null;
                        deleteForm.clearErrors();
                    }
                }
            "
            ><DialogContent
                ><DialogHeader
                    ><DialogTitle>Delete role?</DialogTitle
                    ><DialogDescription
                        >Delete {{ deleteTarget?.name }}? Roles assigned to
                        members or invitations cannot be
                        deleted.</DialogDescription
                    ></DialogHeader
                ><InputError :message="deleteForm.errors.role" />
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        @click="deleteTarget = null"
                        >Cancel</Button
                    ><Button
                        type="button"
                        variant="destructive"
                        :disabled="deleteForm.processing"
                        @click="deleteRole"
                        >Delete role</Button
                    >
                </div></DialogContent
            ></Dialog
        >
    </main>
</template>
