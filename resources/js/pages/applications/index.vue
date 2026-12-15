<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShSilentAction, ShTable } from '@iankibetsh/sh-tailwind';
import { ArrowUpRight, ClipboardList, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { pathways, statuses } from './labels';

definePage({ title: 'Ethics applications' });

const user = useUserStore();
const router = useRouter();
const route = useRoute();
const status = ref('');
const columns = [
    { name: 'title', label: 'Study', sortable: true },
    { name: 'status', label: 'Status', sortable: true },
    { name: 'pathway', label: 'Review pathway', sortable: true },
    { name: 'updated_at', label: 'Last updated', sortable: true },
];
const canApply = computed(() => user.isAllowedTo('ethics.apply'));
const statusOptions = computed(() => canApply.value ? statuses
    : Object.fromEntries(Object.entries(statuses).filter(([key]) => key !== 'draft')));
const canManage = computed(() => user.isAllowedTo('ethics.manage') || user.isAllowedTo('ethics.decide'));
const canReview = computed(() => user.isAllowedTo('ethics.review'));
const assigned = computed(() => route.query.queue === 'assigned' || (canReview.value && !canApply.value && !canManage.value));
const applicationPath = (row) => row.status === 'draft' ? `/applications/drafts/${row.id}` : `/applications/${row.id}`;
const params = computed(() => ({ status: status.value, ...(assigned.value ? { queue: 'assigned' } : {}) }));
const title = computed(() => assigned.value ? 'Assigned reviews' : canManage.value ? 'Ethics review queue' : 'My applications');
</script>

<template>
    <section v-if="user.isAllowedTo('ethics.access')" class="space-y-6">
        <header class="rounded-2xl border border-line bg-surface p-6 sm:p-8">
            <span class="mb-5 inline-grid size-11 place-items-center rounded-xl bg-primary-soft text-primary-strong">
                <ClipboardList :size="22" />
            </span>
            <div class="flex flex-wrap items-end justify-between gap-5">
                <div>
                    <h1 class="text-3xl font-semibold tracking-tight text-fg sm:text-4xl">{{ title }}</h1>
                    <p v-if="assigned" class="mt-2 text-sm text-fg-muted">Open your assignments, declare conflicts, and review the latest submissions.</p>
                    <p v-else-if="canApply" class="mt-2 text-sm text-fg-muted">Submit protocols, respond to requests, and view decisions.</p>
                    <p v-else-if="canManage" class="mt-2 text-sm text-fg-muted">Screen incoming studies and track their progress through review.</p>
                    <p v-else class="mt-2 text-sm text-fg-muted">Declare conflicts of interest and review the studies assigned to you.</p>
                </div>
                <ShSilentAction v-if="canApply && !assigned" url="ethics/drafts:start" disable-success-message @success="result => router.push(`/applications/drafts/${result.data.id}`)" btn-class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-3 text-sm font-semibold text-on-primary hover:bg-primary-hover">
                    <Plus :size="17" /> New application
                </ShSilentAction>
            </div>
        </header>

        <div v-if="canReview && (canApply || canManage)" class="flex flex-wrap items-center gap-2">
            <RouterLink to="/applications" class="rounded-lg border border-line px-3 py-2 text-sm font-semibold" :class="assigned ? 'text-fg-muted' : 'bg-primary-soft text-primary-strong'" @click="status = ''">
                {{ canManage ? 'All cases' : 'My applications' }}
            </RouterLink>
            <RouterLink :to="{ path: '/applications', query: { queue: 'assigned' } }" class="rounded-lg border border-line px-3 py-2 text-sm font-semibold" :class="assigned ? 'bg-primary-soft text-primary-strong' : 'text-fg-muted'" @click="status = ''">
                Assigned reviews
            </RouterLink>
        </div>
        <div class="flex items-center gap-3">
            <label for="application-status" class="text-sm font-semibold text-fg">Status</label>
            <select id="application-status" v-model="status" class="rounded-lg border border-line bg-surface px-3 py-2 text-sm text-fg">
                <option value="">All statuses</option>
                <option v-for="(label, key) in statusOptions" :key="key" :value="key">{{ label }}</option>
            </select>
        </div>

        <ShTable
            endpoint="ethics/applications:list"
            :columns="columns"
            :params="params"
            :cache="false"
            @row-click="row => router.push(applicationPath(row))"
            sort-by="updated_at"
            sort-method="desc"
        >
            <template #cell-title="{ row }">
                <RouterLink :to="applicationPath(row)" class="font-semibold text-fg hover:text-primary-strong" @click.stop>{{ row.title }}</RouterLink>
                <p class="mt-1 text-xs text-fg-muted">{{ row.institution }} · #{{ row.id }}</p>
                <RouterLink v-if="row.pending_requests && canManage" :to="{ path: applicationPath(row), query: { tab: 'review' } }" class="mt-1 inline-block text-xs font-semibold text-primary-strong" @click.stop>
                    {{ row.pending_requests }} reviewer {{ row.pending_requests === 1 ? 'question' : 'questions' }}
                </RouterLink>
            </template>
            <template #cell-status="{ value }">
                <span class="inline-block rounded-full bg-primary-soft px-2.5 py-1 text-xs font-medium text-primary-strong">{{ statuses[value] }}</span>
            </template>
            <template #cell-pathway="{ row, value }">{{ row.status === 'draft' ? '—' : pathways[value] }}</template>
            <template #cell-updated_at="{ value }">{{ new Date(value).toLocaleDateString() }}</template>
            <template #actions="{ row }">
                <RouterLink :to="applicationPath(row)" class="inline-flex items-center gap-1 text-sm font-semibold text-primary-strong" @click.stop>
                    {{ row.status === 'draft' ? 'Resume' : 'Open' }} <ArrowUpRight :size="15" />
                </RouterLink>
            </template>
        </ShTable>
    </section>
    <p v-else class="text-fg-muted">Your account does not have access to ethics applications.</p>
</template>
