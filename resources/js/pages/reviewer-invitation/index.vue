<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShForm } from '@iankibetsh/sh-tailwind';
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';

definePage({ title: 'Accept reviewer invitation' });

const user = useUserStore();
const router = useRouter();
const route = useRoute();
const code = computed(() => new URLSearchParams(route.hash.slice(1)).get('code'));
const fields = computed(() => [
    { name: 'name', label: 'Full name', required: true, value: user.user?.name, props: { autocomplete: 'name' } },
    { name: 'code', label: 'Invitation code', required: true, value: code.value, autocomplete: 'one-time-code' },
]);

async function accepted() {
    await user.fetchUser('auth/user:current');
    await router.push({ path: '/applications', query: { queue: 'assigned' } });
}
</script>

<template>
    <section class="mx-auto max-w-lg rounded-2xl border border-line bg-surface p-6">
        <h1 class="text-2xl font-semibold text-fg">Accept reviewer invitation</h1>
        <p class="mb-5 mt-2 text-sm text-fg-muted">
            <template v-if="code">Accept the invitation with <strong>{{ user.user?.email }}</strong>.</template>
            <template v-else>Enter the code sent to <strong>{{ user.user?.email }}</strong>.</template>
        </p>
        <ShForm v-if="user.isAllowedTo('ethics.accept_invitation')" :key="code" action="ethics/reviewers:accept" :fields="fields"
            submit-label="Accept invitation" success-message="Reviewer access enabled" @success="accepted" />
        <p v-else class="text-sm text-fg-muted">Sign in with the account that received the reviewer invitation.</p>
    </section>
</template>
