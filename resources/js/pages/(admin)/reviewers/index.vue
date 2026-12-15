<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm, ShTable } from '@iankibetsh/sh-tailwind';
import { MailPlus } from '@lucide/vue';
import { ref } from 'vue';

definePage({ title: 'Independent reviewers' });

const user = useUserStore();
const inviteOpen = ref(false);
const reload = ref(0);
const columns = [
    { name: 'email', label: 'Email', sortable: true },
    { name: 'account', label: 'Reviewer' },
    { name: 'status', label: 'Status' },
];
const fields = [{ name: 'email', label: 'Reviewer email', type: 'email', required: true }];
const initial = ref(null);

function invite(email = '') {
    initial.value = { email };
    inviteOpen.value = true;
}

function sent() {
    inviteOpen.value = false;
    reload.value++;
}

function status(row) {
    if (row.accepted_by) return 'Active';
    return new Date(row.expires_at) > new Date() ? 'Invitation pending' : 'Invitation expired';
}
</script>

<template>
    <section v-if="user.isAllowedTo('ethics.manage')" class="space-y-5">
        <header class="flex flex-wrap items-end justify-between gap-4 rounded-2xl border border-line bg-surface p-6">
            <div>
                <h1 class="text-3xl font-semibold tracking-tight text-fg">Independent reviewers</h1>
                <p class="mt-2 text-sm text-fg-muted">Invite external reviewers. They become available for assignment after accepting.</p>
            </div>
            <button type="button" class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary" @click="invite()">
                <MailPlus :size="17" /> Invite reviewer
            </button>
        </header>
        <ShTable endpoint="ethics/reviewers:directory" :columns="columns" :cache="false" :reload="reload" sort-by="email">
            <template #cell-account="{ row }">{{ row.account?.name || '—' }}</template>
            <template #cell-status="{ row }"><span class="rounded-full bg-primary-soft px-2.5 py-1 text-xs font-medium text-primary-strong">{{ status(row) }}</span></template>
            <template #actions="{ row }">
                <button v-if="!row.accepted_by" type="button" class="text-sm font-semibold text-primary-strong" @click="invite(row.email)">Resend</button>
            </template>
        </ShTable>
        <ShDialogForm
            v-model:open="inviteOpen"
            title="Invite an independent reviewer"
            action="ethics/reviewers:invite"
            :fields="fields"
            :current-data="initial"
            submit-label="Send invitation"
            success-message="Reviewer invitation queued"
            @success="sent"
        />
    </section>
    <p v-else class="text-fg-muted">Your account does not have access to the reviewer directory.</p>
</template>
