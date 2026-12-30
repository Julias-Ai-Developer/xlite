<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { login, register } from '@/routes';

const props = defineProps<{
    valid: boolean;
    householdName: string | null;
    token: string | null;
    authenticated: boolean;
    errors: { invitation?: string };
}>();
const form = useForm({});
function accept() {
    if (props.token) form.post(`/invitations/${props.token}/accept`);
}
</script>

<template>
    <Head title="Household invitation" />
    <main
        class="flex min-h-screen items-center justify-center bg-background p-6"
    >
        <div class="w-full max-w-md rounded-2xl border bg-card p-8 shadow-sm">
            <p
                class="text-sm font-semibold text-emerald-700 dark:text-emerald-400"
            >
                Xlite
            </p>
            <template v-if="valid">
                <h1 class="mt-3 text-2xl font-semibold">
                    Join {{ householdName }}
                </h1>
                <p class="mt-3 text-sm leading-6 text-muted-foreground">
                    You’ve been invited to join this household. Accepting gives
                    you member access to its shared expenses.
                </p>
                <p
                    v-if="errors.invitation"
                    role="alert"
                    class="mt-4 text-sm text-destructive"
                >
                    {{ errors.invitation }}
                </p>
                <form
                    v-if="authenticated"
                    class="mt-6"
                    @submit.prevent="accept"
                >
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800 disabled:opacity-50"
                    >
                        Accept invitation
                    </button>
                </form>
                <div v-else class="mt-6 flex flex-wrap gap-3">
                    <Link
                        :href="login()"
                        class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-800"
                        >Sign in</Link
                    >
                    <Link
                        :href="register()"
                        class="rounded-md border px-4 py-2 text-sm font-medium"
                        >Create an account</Link
                    >
                </div>
            </template>
            <template v-else>
                <h1 class="mt-3 text-2xl font-semibold">
                    Invitation unavailable
                </h1>
                <p class="mt-3 text-sm leading-6 text-muted-foreground">
                    This link may have expired, been revoked or already been
                    used. Ask the household owner for a new invitation.
                </p>
            </template>
        </div>
    </main>
</template>
