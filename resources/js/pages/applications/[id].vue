<script setup>
import { shApis } from '@iankibetsh/sh-core';
import { ArrowLeft, ClipboardList, Download, FileText, History, Users } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useBreadcrumbLabel } from '@/lib/pageMeta';
import ApplicationActions from './components/ApplicationActions.vue';
import StudyTeamSummary from './components/StudyTeamSummary.vue';
import { answerText, downloadDocument } from './intake';
import { pathways, statuses } from './labels';

definePage({ title: 'Application details' });

const route = useRoute();
const id = Number(route.params.id);
const activeTab = ref(route.query.tab === 'review' ? 'review' : 'application');
const router = useRouter();
const application = ref(null);
const abilities = ref(null);
const error = ref('');
const downloading = ref(null);
const events = {
    screened: 'Screening completed',
    reviewer_assigned: 'Reviewer assigned',
    conflict_cleared: 'Conflict declaration cleared',
    reviewer_recused: 'Reviewer recused',
    review_submitted: 'Review submitted',
    reviewer_information_suggested: 'Reviewer question sent to Secretariat',
    information_requested: 'Information requested',
    response_submitted: 'Applicant response received',
    committee_quorum_confirmed: 'Committee quorum confirmed',
    ...statuses,
};
const eventLabels = { ...events, submitted: 'Application submitted' };

useBreadcrumbLabel(() => application.value?.title ?? 'Application details');

async function load() {
    error.value = '';
    const firstLoad = !application.value;
    try {
        const { data } = await shApis.doPost('ethics/applications:detail', { params: [id] });
        application.value = data.application;
        abilities.value = data.abilities;
        if (firstLoad && abilities.value.confirm_conflict) activeTab.value = 'review';
        if (!isReviewWorkspace.value && activeTab.value === 'review') activeTab.value = 'application';
    } catch (reason) {
        application.value = null;
        if (reason.response?.status === 404 && abilities.value?.confirm_conflict) {
            await router.push(backToApplications.value);
            return;
        }
        error.value = reason.response?.status === 404 ? 'This application is unavailable.' : 'Unable to load the application.';
    }
}

async function download(file) {
    downloading.value = file.id;
    try {
        await downloadDocument(id, file);
    } finally {
        downloading.value = null;
    }
}

const files = computed(() => application.value?.events.flatMap(event =>
    event.documents.map(file => ({ ...file, version: event.version }))) ?? []);

const isReviewWorkspace = computed(() => !!(abilities.value?.manage || abilities.value?.decide
    || abilities.value?.confirm_conflict || abilities.value?.suggest_information));
const backToApplications = computed(() => abilities.value && !abilities.value.manage && !abilities.value.decide
    && (abilities.value.confirm_conflict || abilities.value.suggest_information)
    ? { path: '/applications', query: { queue: 'assigned' } }
    : '/applications');
const latestCorrespondence = computed(() => application.value?.events.filter(event =>
    ['information_requested', 'response_submitted', 'approved', 'not_approved', 'exempt_determination', 'deferred', 'conditional_approval'].includes(event.type)
).slice(0, 2) ?? []);
const questions = computed(() => application.value?.information_requests?.filter(item =>
    !item.sent && item.version === application.value.version,
).length ?? 0);
const tabs = computed(() => [
    { key: 'application', label: 'Application', icon: ClipboardList },
    ...(isReviewWorkspace.value ? [{ key: 'review', label: 'Review and requests', icon: Users }] : []),
    { key: 'activity', label: 'Activity', icon: History },
]);

onMounted(load);
</script>

<template>
    <section class="space-y-5">
        <RouterLink :to="backToApplications" class="inline-flex items-center gap-2 text-sm font-semibold text-primary-strong">
            <ArrowLeft :size="16" /> Applications
        </RouterLink>

        <div v-if="error" role="alert" class="rounded-xl border border-line bg-surface p-5 text-fg">{{ error }}</div>
        <p v-else-if="!application" role="status" class="text-sm text-fg-muted">Loading application…</p>
        <template v-else>
            <header class="rounded-2xl border border-line bg-surface p-6 sm:p-8">
                <div class="flex flex-wrap items-center gap-2 text-sm text-fg-muted">
                    <span>Application #{{ application.id }}</span>
                    <span aria-hidden="true">·</span>
                    <span>{{ pathways[application.pathway] }}</span>
                    <span class="rounded-full bg-primary-soft px-2.5 py-1 text-xs font-semibold text-primary-strong">{{ statuses[application.status] }}</span>
                </div>
                <h1 class="mt-3 text-3xl font-semibold tracking-tight text-fg sm:text-4xl">{{ application.title }}</h1>
                <p class="mt-2 text-fg-muted">{{ application.institution }}</p>
                <p v-if="application.applicant" class="mt-1 break-all text-sm text-fg-muted">{{ application.applicant.name }} · {{ application.applicant.email }}</p>
                <p v-if="application.summary" class="mt-6 max-w-prose whitespace-pre-wrap text-sm leading-7 text-fg">{{ application.summary }}</p>
            </header>

            <nav aria-label="Case sections" class="flex flex-wrap gap-1 rounded-xl border border-line bg-surface p-1.5">
                <button v-for="tab in tabs" :key="tab.key" type="button" :aria-current="activeTab === tab.key ? 'true' : undefined"
                    class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold"
                    :class="activeTab === tab.key ? 'bg-primary-soft text-primary-strong' : 'text-fg-muted hover:bg-muted'"
                    @click="activeTab = tab.key">
                    <component :is="tab.icon" :size="16" /> {{ tab.label }}
                    <span v-if="tab.key === 'review' && questions" class="rounded-full bg-surface px-1.5 text-xs tabular-nums">{{ questions }}</span>
                </button>
            </nav>

            <div class="grid min-w-0 items-start gap-5" :class="activeTab === 'activity' || activeTab === 'review' ? '' : 'lg:grid-cols-[minmax(0,1fr)_minmax(250px,0.42fr)]'">
                <div v-if="activeTab === 'application'" class="min-w-0 space-y-5">
                    <section v-if="latestCorrespondence.length" class="rounded-2xl border border-line bg-surface p-5 sm:p-6">
                        <h2 class="text-lg font-semibold text-fg">Latest correspondence</h2>
                        <div v-for="event in latestCorrespondence" :key="event.id" class="mt-3 rounded-lg border border-line p-3">
                            <p class="text-xs font-semibold text-primary-strong">{{ eventLabels[event.type] }} · Version {{ event.version }}</p>
                            <p class="mt-1 whitespace-pre-wrap break-words text-sm text-fg">{{ event.message }}</p>
                        </div>
                    </section>
                    <section v-if="files.length" class="rounded-2xl border border-line bg-surface p-5 sm:p-6">
                        <h2 class="text-lg font-semibold text-fg">Documents</h2>
                        <ul class="mt-3 divide-y divide-line">
                            <li v-for="file in files" :key="file.id" class="flex items-center gap-3 py-3">
                                <FileText class="shrink-0 text-primary-strong" :size="19" />
                                <div class="min-w-0 grow">
                                    <p class="break-all text-sm font-medium text-fg">{{ file.name }}</p>
                                    <p class="text-xs text-fg-muted">Version {{ file.version }} · {{ application.attachment_labels?.[file.kind] ?? file.kind.replaceAll('_', ' ') }}</p>
                                </div>
                                <button type="button" :aria-label="`Download ${file.name}`" :disabled="downloading !== null" class="shrink-0 rounded-lg p-2 text-primary-strong hover:bg-primary-soft disabled:opacity-50" @click="download(file)">
                                    <Download :size="18" />
                                </button>
                            </li>
                        </ul>
                    </section>

                    <section v-if="application.intake" class="rounded-2xl border border-line bg-surface p-5 sm:p-6">
                        <h2 class="text-lg font-semibold text-fg">Application answers</h2>
                        <details v-for="section in application.intake.filter(item => item.answers.length)" :key="section.title" class="mt-3 rounded-lg border border-line p-3">
                            <summary class="cursor-pointer text-sm font-semibold text-fg">{{ section.title }}</summary>
                            <dl class="mt-4 space-y-4 text-sm">
                                <div v-for="(answer, index) in section.answers" :key="index">
                                    <dt class="font-medium text-fg">{{ answer.label }}</dt>
                                    <dd v-if="answer.type === 'study_team'" class="mt-2"><StudyTeamSummary :team="answer.value" /></dd>
                                    <dd v-else class="mt-1 whitespace-pre-wrap break-words text-fg-muted">{{ answerText(answer.value) || '—' }}</dd>
                                </div>
                            </dl>
                        </details>
                    </section>

                </div>

                <aside v-if="activeTab === 'application' && isReviewWorkspace" class="rounded-2xl border border-line bg-surface p-5">
                    <h2 class="font-semibold text-fg">Case overview</h2>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div>
                            <dt class="text-fg-muted">Current version</dt>
                            <dd class="font-medium text-fg">Version {{ application.version }}</dd>
                        </div>
                        <div v-if="application.submitted_at">
                            <dt class="text-fg-muted">Submitted</dt>
                            <dd class="font-medium text-fg">{{ new Date(application.submitted_at).toLocaleDateString() }}</dd>
                        </div>
                        <div v-if="application.reviewers">
                            <dt class="text-fg-muted">Assigned reviewers</dt>
                            <dd class="font-medium text-fg">{{ application.reviewers.length }}</dd>
                        </div>
                    </dl>
                    <button type="button" class="mt-5 rounded-lg border border-line px-3 py-2 text-sm font-semibold text-primary-strong" @click="activeTab = 'review'">
                        Open review workspace
                    </button>
                </aside>

                <ApplicationActions v-if="activeTab === 'review' || (activeTab === 'application' && !isReviewWorkspace)"
                    :application="application" :abilities="abilities" @saved="load" />

                <section v-if="activeTab === 'activity'" class="rounded-2xl border border-line bg-surface p-5 sm:p-6">
                    <h2 class="text-lg font-semibold text-fg">Application history</h2>
                    <p v-if="!application.events.length" class="mt-3 text-sm text-fg-muted">No activity is available yet.</p>
                    <ol v-else class="mt-3 divide-y divide-line">
                        <li v-for="event in application.events" :key="event.id" class="py-4">
                            <div class="flex flex-wrap justify-between gap-1 text-sm">
                                <p class="font-semibold text-fg">{{ eventLabels[event.type] }}</p>
                                <time class="text-fg-muted" :datetime="event.created_at">{{ new Date(event.created_at).toLocaleString() }}</time>
                            </div>
                            <p class="mt-1 text-xs text-fg-muted">
                                Version {{ event.version }}<template v-if="event.actor"> · {{ event.actor }}</template><template v-if="!event.applicant_visible"> · Internal</template>
                            </p>
                            <p v-if="event.message" class="mt-2 whitespace-pre-wrap break-words text-sm leading-6 text-fg">{{ event.message }}</p>
                        </li>
                    </ol>
                </section>
            </div>
        </template>
    </section>
</template>
