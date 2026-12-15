<script setup>
import { ShConfirmAction } from '@iankibetsh/sh-tailwind';
import { CircleAlert, CircleCheck, Download, FileUp, RotateCw, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import { downloadDocument } from '../intake';

const props = defineProps({
    applicationId: { type: Number, required: true },
    field: { type: Object, required: true },
    documents: { type: Array, required: true },
    uploads: { type: Object, required: true },
    disabled: { type: Boolean, default: false },
});

const emit = defineEmits(['removed']);
const picker = ref(null);
const depth = ref(0);
const errors = ref([]);
const removing = ref(null);
const base = computed(() => `streamline?stream=ethics/drafts&params[0]=${props.applicationId}`);
const files = computed(() => props.documents.filter(file => file.kind === props.field.key));
const jobs = computed(() => props.uploads.jobs.value.filter(job => job.key === props.field.key));
const pending = computed(() => props.uploads.pending.value.filter(item =>
    item.field_key === props.field.key && !jobs.value.some(job => job.uploadId === item.id),
));
const limit = computed(() => props.field.max_files ?? 1);
const slots = computed(() => limit.value - files.value.length
    - jobs.value.filter(job => ['queued', 'uploading', 'retrying'].includes(job.state)).length);
const countLabel = computed(() => limit.value === 1 ? '1 file' : `Up to ${limit.value} files`);

function choose(files) {
    if (!files?.length || props.disabled) return;

    errors.value = props.uploads.enqueue(props.field.key, Array.from(files), slots.value);
}

function drop(event) {
    depth.value = 0;
    choose(event.dataTransfer.files);
}

function retry(job) {
    if (slots.value < 1 || props.disabled) return;
    errors.value = [];
    props.uploads.retry(job);
}

async function discard(item) {
    removing.value = item.id;
    errors.value = [];
    try {
        await props.uploads.discard(item.id);
    } catch {
        errors.value = ['Could not remove the unfinished upload. Try again.'];
    } finally {
        removing.value = null;
    }
}
</script>

<template>
    <div class="rounded-xl border border-line bg-surface p-4">
        <div class="flex flex-wrap items-baseline justify-between gap-1">
            <p :id="`attachment-${field.key}`" class="text-sm font-semibold text-fg">
                {{ field.label }}<span v-if="field.required" aria-hidden="true"> *</span>
            </p>
            <p class="text-xs tabular-nums text-fg-muted">{{ files.length }} / {{ limit }}</p>
        </div>
        <p v-if="field.hint" class="mt-1 text-xs text-fg-muted">{{ field.hint }}</p>

        <div v-if="slots > 0" class="mt-3" @dragenter.prevent="depth++" @dragover.prevent @dragleave.prevent="depth = Math.max(0, depth - 1)" @drop.prevent="drop">
            <input :id="`file-${field.key}`" ref="picker" type="file" accept=".pdf,.docx" :multiple="slots > 1" :disabled="disabled" tabindex="-1"
                :aria-labelledby="`attachment-${field.key}`" class="sr-only" @change="choose($event.target.files); $event.target.value = ''" />
            <button type="button" :disabled="disabled" :aria-label="`Choose files for ${field.label}`"
                class="flex w-full items-center gap-3 rounded-xl border border-dashed px-4 py-4 text-left transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary disabled:opacity-50 sm:gap-4"
                :class="depth ? 'border-primary bg-primary-soft' : 'border-line-strong bg-canvas hover:border-primary hover:bg-primary-soft/40'"
                @click="picker?.click()">
                <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-primary-soft text-primary-strong"><FileUp :size="20" /></span>
                <span class="min-w-0">
                    <span class="block text-sm font-semibold text-fg">Drop files here or <span class="text-primary-strong underline underline-offset-2">browse</span></span>
                    <span class="mt-0.5 block text-xs text-fg-muted">{{ countLabel }} · PDF or DOCX · 8 MB per file</span>
                </span>
            </button>
        </div>

        <ul v-if="errors.length" role="alert" class="mt-3 space-y-1 text-sm text-red-700 dark:text-red-300">
            <li v-for="error in errors" :key="error">{{ error }}</li>
        </ul>

        <ul v-if="jobs.length || pending.length || files.length" class="mt-3 space-y-2">
            <li v-for="job in jobs" :key="job.id" class="rounded-lg border border-line px-3 py-2.5">
                <div class="flex items-center gap-2">
                    <CircleAlert v-if="job.state === 'failed'" :size="16" class="shrink-0 text-red-700 dark:text-red-300" />
                    <FileUp v-else :size="16" class="shrink-0 text-primary-strong" />
                    <p class="min-w-0 grow break-all text-sm font-medium text-fg">{{ job.file.name }}</p>
                    <template v-if="job.state === 'failed'">
                        <button type="button" :disabled="slots < 1 || disabled" class="inline-flex shrink-0 items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-primary-strong hover:bg-primary-soft disabled:opacity-50" @click="retry(job)"><RotateCw :size="14" /> Retry</button>
                        <button type="button" :aria-label="`Remove ${job.file.name} from uploads`" class="shrink-0 rounded-md p-1 text-fg-muted hover:bg-muted" @click="uploads.remove(job)"><X :size="16" /></button>
                    </template>
                    <p v-else class="shrink-0 text-xs tabular-nums text-fg-muted" role="status">
                        {{ job.state === 'queued' ? 'Queued' : job.state === 'retrying' ? 'Retrying…' : job.state === 'removing' ? 'Removing…' : job.progress === 100 ? 'Checking file…' : `${job.progress}%` }}
                    </p>
                </div>
                <p v-if="job.state === 'failed'" role="alert" class="mt-2 text-xs text-red-700 dark:text-red-300">{{ job.error }}</p>
                <progress v-else :value="job.progress" max="100" :aria-label="`Upload progress for ${job.file.name}`" class="mt-2 block h-1.5 w-full overflow-hidden rounded-full bg-muted accent-primary" />
            </li>

            <li v-for="item in pending" :key="item.id" class="flex items-center gap-3 rounded-lg border border-line px-3 py-2.5">
                <CircleAlert :size="16" class="shrink-0 text-fg-muted" />
                <div class="min-w-0 grow">
                    <p class="break-all text-sm font-medium text-fg">{{ item.name }}</p>
                    <p class="text-xs text-fg-muted">Choose this file again to resume.</p>
                </div>
                <button type="button" :disabled="removing !== null" class="shrink-0 text-xs font-semibold text-fg-muted hover:text-fg" @click="discard(item)">Remove</button>
            </li>

            <li v-for="file in files" :key="file.id" class="flex items-center gap-2 rounded-lg border border-line px-3 py-2.5">
                <CircleCheck :size="16" class="shrink-0 text-primary-strong" aria-label="Uploaded" />
                <button type="button" class="flex min-w-0 grow items-center justify-between gap-2 break-all text-left text-sm font-semibold text-primary-strong hover:underline" @click="downloadDocument(applicationId, file)">
                    {{ file.name }} <Download :size="15" class="shrink-0" />
                </button>
                <ShConfirmAction
                    :url="`${base}&action=removeDocument&params[1]=${file.id}`"
                    title="Remove this attachment?"
                    btn-class="shrink-0 px-1 text-xs font-semibold text-fg-muted hover:text-fg"
                    @success="emit('removed', file.id)">
                    Remove
                </ShConfirmAction>
            </li>
        </ul>
    </div>
</template>
