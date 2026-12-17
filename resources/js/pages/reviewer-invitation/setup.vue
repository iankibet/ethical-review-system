<script setup>
import { getAuthStrategy, shApis, useUserStore } from '@iankibetsh/sh-core';
import { ShForm } from '@iankibetsh/sh-tailwind';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { rememberEmail, syncPasskeyAvailability } from '@/lib/rememberedAccount';

definePage({
    meta: {
        auth: false,
        guest: true,
        allowAuthenticated: true,
        title: 'Reviewer invitation',
        heading: { title: 'Accept your reviewer invitation' },
    },
});

const route = useRoute();
const router = useRouter();
const userStore = useUserStore();
const code = computed(() => new URLSearchParams(route.hash.slice(1)).get('code'));
const invitation = ref(null);
const loading = ref(false);
const error = ref('');
const unavailable = 'This invitation link is invalid, has expired, or has already been used. Ask the Secretariat for a new invitation.';
const fields = [
    { name: 'name', label: 'Full name', required: true, props: { autocomplete: 'name' } },
    { name: 'phone', type: 'phone', label: 'Phone number', countryCode: 'KE', required: true },
    { name: 'password', type: 'password', label: 'Choose a password', helper: 'Use at least 8 characters.', autocomplete: 'new-password', required: true },
];

async function loadInvitation() {
    const invitationCode = code.value;
    invitation.value = null;
    error.value = '';
    if (!/^[a-f0-9]{32}$/i.test(invitationCode ?? '')) {
        loading.value = false;
        error.value = unavailable;
        return;
    }

    loading.value = true;
    try {
        const { data } = await shApis.doPost('auth/guest:reviewerInvitation', { code: invitationCode });
        if (code.value === invitationCode) invitation.value = data;
    } catch (reason) {
        if (code.value === invitationCode) {
            error.value = reason.response?.status === 410 ? unavailable : 'Unable to check the invitation. Try again.';
        }
    } finally {
        if (code.value === invitationCode) loading.value = false;
    }
}

watch(code, loadInvitation, { immediate: true });

function setupFailed(reason) {
    if ([409, 410].includes(reason.response?.status)) loadInvitation();
}

async function registered(response) {
    rememberEmail(response.user.email);
    syncPasskeyAvailability(response.user.email, response.has_passkeys);
    getAuthStrategy().setToken(response.token);
    await userStore.fetchUser('auth/user:current');
    await router.replace({ path: '/applications', query: { queue: 'assigned' } });
}
</script>

<template>
    <p v-if="loading" role="status" class="text-sm text-fg-muted">Checking your invitation…</p>
    <div v-else-if="error" class="space-y-4">
        <p role="alert" class="text-sm text-fg">{{ error }}</p>
        <button v-if="error !== unavailable" type="button" class="text-sm font-semibold text-primary-strong" @click="loadInvitation">
            Try again
        </button>
        <RouterLink v-else to="/login" class="inline-block text-sm font-semibold text-primary-strong">Go to sign in</RouterLink>
    </div>
    <div v-else-if="invitation" class="space-y-5">
        <p class="break-words text-sm leading-6 text-fg-muted">
            <template v-if="invitation.existing_account">Continue with your existing account for <strong>{{ invitation.email }}</strong>.</template>
            <template v-else>Set up reviewer access for <strong>{{ invitation.email }}</strong>.</template>
        </p>
        <RouterLink v-if="invitation.existing_account" :to="{ path: '/reviewer-invitation', hash: route.hash }"
            class="inline-flex rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary">
            Continue to acceptance
        </RouterLink>
        <ShForm v-else action="auth/guest:registerReviewer" :fields="fields" :pre-submit="data => ({ ...data, code })"
            submit-label="Set up reviewer access" success-message="Reviewer access enabled" @success="registered" @error="setupFailed" />
    </div>
</template>
