<script setup>
import { shApis } from '@iankibetsh/sh-core';
import { ArrowLeft, Check } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import DraftAttachment from '../components/DraftAttachment.vue';
import StudyTeam from '../components/StudyTeam.vue';
import StudyTeamSummary from '../components/StudyTeamSummary.vue';
import { useDraftUploads } from '../draftUploads';
import { answerText, visibleFields } from '../intake';

definePage({ title: 'Ethics application draft' });

const id = Number(useRoute().params.id);
const router = useRouter();
const draft = ref(null);
const answers = ref({});
const documents = ref([]);
const uploads = useDraftUploads(id, uploadFinished);
const uploading = uploads.working;
const step = ref(0);
const revision = ref(0);
const errors = ref({});
const pageError = ref('');
const saveError = ref('');
const dirty = ref(false);
const busy = ref(false);
const saving = ref(false);
const submittedId = ref(null);
let timer;
let inFlight;
let change = 0;

const steps = computed(() => draft.value?.steps ?? []);
const visible = computed(() => visibleFields(steps.value, answers.value));
const fields = computed(() => steps.value[step.value]?.fields.filter(field => visible.value.has(field.key)) ?? []);
const reviewing = computed(() => step.value === steps.value.length);

async function request(action, payload = {}) {
    const { data } = await shApis.doPost(`ethics/drafts:${action}`, { params: [id], ...payload });
    return data;
}

function markSubmitted(applicationId) {
    submittedId.value = applicationId;
    dirty.value = false;
    clearTimeout(timer);
}

function openSubmission() {
    return router.replace(`/applications/${submittedId.value}`);
}

async function load() {
    if (!Number.isSafeInteger(id) || id < 1) {
        pageError.value = 'This application draft is unavailable.';
        return;
    }
    try {
        const result = await request('detail');
        if (result.submitted) {
            markSubmitted(result.id);
            await openSubmission();
            return;
        }
        draft.value = result.draft;
        answers.value = result.draft.answers;
        documents.value = result.draft.documents;
        uploads.pending.value = result.draft.pending_uploads ?? [];
        step.value = result.draft.step;
        revision.value = result.draft.revision;
    } catch {
        pageError.value = 'This application draft is unavailable.';
    }
}

function changed() {
    if (submittedId.value) return;
    dirty.value = true;
    change++;
    clearTimeout(timer);
    timer = setTimeout(flush, 600);
}

function setAnswer(key, value) {
    answers.value[key] = value === '' ? null : value;
    for (const name of Object.keys(errors.value)) {
        if (name === key || name.startsWith(key + '.')) delete errors.value[name];
    }
    changed();
}

function toggleOption(key, option, checked) {
    const selected = answers.value[key] ?? [];
    setAnswer(key, checked ? [...selected, option] : selected.filter(value => value !== option));
}

async function flush(redirectOnSubmitted = true) {
    clearTimeout(timer);
    if (submittedId.value) return true;
    if (inFlight) {
        if (!await inFlight) return false;
        return flush(redirectOnSubmitted);
    }
    if (!dirty.value) return true;

    const sentChange = change;
    saving.value = true;
    saveError.value = '';
    inFlight = (async () => {
        try {
            const data = await request('save', {
                step: step.value, revision: revision.value, answers: { ...answers.value },
            });
            if (data.submitted) {
                markSubmitted(data.id);
                if (redirectOnSubmitted) void openSubmission();
            } else {
                revision.value = data.revision;
                if (sentChange === change) dirty.value = false;
            }
            return true;
        } catch (reason) {
            saveError.value = Object.values(reason.response?.data?.errors ?? {})[0]?.[0] ?? 'Draft could not be saved. Retry to keep your latest edits.';
            return false;
        }
    })();

    try {
        return await inFlight;
    } finally {
        inFlight = null;
        saving.value = false;
    }
}

async function goTo(next) {
    if (busy.value || next === step.value) return;
    busy.value = true;
    step.value = next;
    changed();
    await flush();
    busy.value = false;
}

async function submit() {
    if (busy.value || uploading.value) return;
    busy.value = true;
    try {
        if (!await flush() || submittedId.value) return;

        const data = await request('submit', { revision: revision.value });
        markSubmitted(data.id);
        await openSubmission();
    } catch (reason) {
        const status = reason.response?.status;
        if (!status || status === 404 || status >= 500) {
            const current = await request('detail').catch(() => null);
            if (current?.submitted) {
                markSubmitted(current.id);
                await openSubmission();
                return;
            }
        }

        errors.value = reason.response?.data?.errors ?? {};
        const missingStep = steps.value.findIndex(({ fields }) => fields.some(field =>
            Object.keys(errors.value).some(key => key === field.key || key.startsWith(field.key + '.')),
        ));
        if (missingStep >= 0) {
            try {
                const current = await request('detail');
                if (current.submitted) {
                    markSubmitted(current.id);
                    await openSubmission();
                    return;
                }
                uploads.pending.value = current.draft.pending_uploads;
            } catch {
                // Keep the cached draft and show the submission errors.
            }
            step.value = missingStep;
            changed();
            await flush();
            await router.push({ hash: '#fields' });
        } else {
            saveError.value = Object.values(errors.value)[0]?.[0] ?? 'Unable to submit the application.';
        }
    } finally {
        busy.value = false;
    }
}

function uploadFinished(file) {
    if (!documents.value.some(item => item.id === file.id)) documents.value.push(file);
    delete errors.value[file.kind];
}

const fieldErrors = (key) => Object.entries(errors.value)
    .filter(([name]) => name === key || name.startsWith(key + '.'))
    .flatMap(([, messages]) => messages);

function warnUnsaved(event) {
    if (dirty.value || uploading.value) {
        event.preventDefault();
        event.returnValue = true;
    }
}

onMounted(() => {
    load();
    window.addEventListener('beforeunload', warnUnsaved);
});
onBeforeRouteLeave(() => {
    if (submittedId.value) return true;

    if (uploading.value) {
        saveError.value = 'Wait for the attachment upload to finish before leaving this draft.';
        return false;
    }

    return flush(false);
});
onBeforeUnmount(() => {
    clearTimeout(timer);
    window.removeEventListener('beforeunload', warnUnsaved);
});
</script>

<template>
    <section class="space-y-5">
        <RouterLink to="/applications" class="inline-flex items-center gap-2 text-sm font-semibold text-primary-strong">
            <ArrowLeft :size="16" /> Applications
        </RouterLink>

        <p v-if="pageError" role="alert" class="text-fg">{{ pageError }}</p>
        <p v-else-if="!draft" role="status" class="text-sm text-fg-muted">Loading your draft…</p>
        <template v-else>
            <header class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-line bg-surface p-5 sm:p-7">
                <div>
                    <h1 class="text-3xl font-semibold tracking-tight text-fg">New ethics application</h1>
                    <p class="mt-1 text-sm text-fg-muted">Draft #{{ id }}</p>
                </div>
                <span class="inline-flex items-center gap-2 text-sm font-medium text-fg-muted" role="status">
                    <Check v-if="!dirty && !saving && !uploading" :size="16" class="text-primary-strong" />
                    {{ saving ? 'Saving…' : dirty ? 'Unsaved changes' : uploading ? 'Attachments uploading…' : 'Draft saved' }}
                </span>
            </header>

            <div v-if="saveError" role="alert" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-surface p-4 text-sm text-fg">
                {{ saveError }}
                <button v-if="dirty" type="button" class="font-semibold text-primary-strong" @click="flush">Retry save</button>
            </div>

            <div class="grid items-start gap-5 md:grid-cols-[15rem_minmax(0,1fr)]">
                <nav aria-label="Application steps" class="rounded-2xl border border-line bg-surface p-3">
                    <ol>
                        <li v-for="(section, index) in [...steps, { title: 'Review and submit' }]" :key="index">
                            <button type="button" :disabled="busy" :aria-current="step === index ? 'step' : undefined"
                                class="flex w-full items-center gap-2 rounded-xl px-3 py-3 text-left text-sm font-semibold"
                                :class="step === index ? 'bg-primary-soft text-primary-strong' : 'text-fg-muted hover:bg-muted'"
                                @click="goTo(index)">
                                <span class="tabular-nums">{{ index + 1 }}.</span> {{ section.title }}
                            </button>
                        </li>
                    </ol>
                </nav>

                <div id="fields" class="min-w-0 rounded-2xl border border-line bg-surface p-5 sm:p-7">
                    <h2 class="text-xl font-semibold text-fg">{{ reviewing ? 'Review and submit' : steps[step].title }}</h2>

                    <div v-if="reviewing" class="mt-5 space-y-6">
                        <p v-if="uploading" role="status" class="rounded-lg bg-muted p-3 text-sm text-fg-muted">Attachments are still uploading.</p>
                        <section v-for="(section, index) in steps" :key="index" class="border-b border-line pb-4">
                            <div class="flex items-center justify-between gap-3">
                                <h3 class="font-semibold text-fg">{{ section.title }}</h3>
                                <button type="button" :disabled="busy" class="text-sm font-semibold text-primary-strong" @click="goTo(index)">Edit</button>
                            </div>
                            <dl class="mt-3 space-y-3">
                                <div v-for="field in section.fields.filter(field => visible.has(field.key))" :key="field.key" class="text-sm">
                                    <dt class="font-medium text-fg">{{ field.label }}</dt>
                                    <dd v-if="field.type === 'study_team'" class="mt-2">
                                        <StudyTeamSummary :team="answers[field.key]" />
                                    </dd>
                                    <dd v-else class="whitespace-pre-wrap break-words text-fg-muted">
                                        {{ (field.type === 'file' ? documents.filter(file => file.kind === field.key).map(file => file.name).join(', ') : answerText(answers[field.key])) || (field.required ? 'Required' : '—') }}
                                    </dd>
                                </div>
                            </dl>
                        </section>
                    </div>

                    <div v-else class="mt-5 space-y-6">
                        <p v-if="Object.keys(errors).length" role="alert" class="text-sm font-semibold text-fg">Complete the required fields before submitting.</p>
                        <div v-for="field in fields" :key="field.key">
                            <DraftAttachment v-if="field.type === 'file'" :application-id="id" :field="field" :documents="documents" :uploads="uploads" :disabled="busy"
                                @removed="fileId => documents = documents.filter(file => file.id !== fileId)" />
                            <StudyTeam v-else-if="field.type === 'study_team'" :field-id="field.key" :model-value="answers[field.key]"
                                @update:model-value="value => setAnswer(field.key, value)" />
                            <fieldset v-else-if="field.type === 'multiselect'" class="space-y-2">
                                <legend class="mb-2 text-sm font-semibold text-fg">{{ field.label }}<span v-if="field.required" aria-hidden="true"> *</span></legend>
                                <label v-for="option in field.options" :key="option" class="flex items-center gap-2 text-sm text-fg">
                                    <input type="checkbox" class="accent-primary" :checked="answers[field.key]?.includes(option)" @change="toggleOption(field.key, option, $event.target.checked)" />
                                    {{ option }}
                                </label>
                            </fieldset>
                            <template v-else>
                                <label :for="field.key" class="mb-2 block text-sm font-semibold text-fg">{{ field.label }}<span v-if="field.required" aria-hidden="true"> *</span></label>
                                <textarea v-if="field.type === 'textarea'" :id="field.key" :value="answers[field.key]" rows="4" maxlength="12000" class="intake-control" @input="setAnswer(field.key, $event.target.value)" />
                                <select v-else-if="field.type === 'select'" :id="field.key" :value="answers[field.key] ?? ''" class="intake-control" @change="setAnswer(field.key, $event.target.value)">
                                    <option value="">Choose an option</option>
                                    <option v-for="option in field.options" :key="option" :value="option">{{ option }}</option>
                                </select>
                                <input v-else :id="field.key" :type="field.type" :value="answers[field.key]" :maxlength="field.type === 'number' ? undefined : 255" :step="field.type === 'number' ? 'any' : undefined" class="intake-control" @input="setAnswer(field.key, $event.target.value)" />
                                <p v-if="field.hint" class="mt-1 text-xs text-fg-muted">{{ field.hint }}</p>
                            </template>
                            <p v-for="message in fieldErrors(field.key)" :key="message" class="mt-2 text-sm text-red-700 dark:text-red-300">{{ message }}</p>
                        </div>
                    </div>

                    <div class="mt-7 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-5">
                        <button type="button" :disabled="step === 0 || busy" class="rounded-lg border border-line px-4 py-2 text-sm font-semibold text-fg disabled:opacity-40" @click="goTo(step - 1)">Back</button>
                        <button v-if="reviewing" type="button" :disabled="busy || uploading" class="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-on-primary disabled:opacity-50" @click="submit">Submit application</button>
                        <button v-else type="button" :disabled="busy" class="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-on-primary disabled:opacity-50" @click="goTo(step + 1)">Save and continue</button>
                    </div>
                </div>
            </div>
        </template>
    </section>
</template>

<style scoped>
@reference '../../../../css/app.css';
.intake-control {
    @apply w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-fg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20;
}
</style>
