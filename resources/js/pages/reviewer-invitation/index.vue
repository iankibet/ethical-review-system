<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShForm } from '@iankibetsh/sh-tailwind';
import { useRouter } from 'vue-router';

definePage({ title: 'Accept reviewer invitation' });

const user = useUserStore();
const router = useRouter();
const fields = [{ name: 'code', label: 'Invitation code', required: true, props: { autocomplete: 'one-time-code' } }];

async function accepted() {
    await user.fetchUser('auth/user:current');
    await router.push({ path: '/applications', query: { queue: 'assigned' } });
}
</script>

<template>
    <section class="mx-auto max-w-lg rounded-2xl border border-line bg-surface p-6">
        <h1 class="text-2xl font-semibold text-fg">Accept reviewer invitation</h1>
        <p class="mb-5 mt-2 text-sm text-fg-muted">Enter the code Busara sent to <strong>{{ user.user?.email }}</strong>.</p>
        <ShForm v-if="user.isAllowedTo('ethics.accept_invitation')" action="ethics/reviewers:accept" :fields="fields"
            submit-label="Accept invitation" success-message="Reviewer access enabled" @success="accepted" />
    </section>
</template>
