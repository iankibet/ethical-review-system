<script setup>
import { ArrowDown, ArrowUp, Plus, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';

const props = defineProps({ modelValue: { type: Array, default: () => [] } });
const emit = defineEmits(['update:modelValue', 'clearValidationErrors']);

const types = {
    text: 'Short text',
    textarea: 'Long text',
    email: 'Email',
    number: 'Number',
    date: 'Date',
    select: 'Single choice',
    multiselect: 'Multiple choices',
    file: 'File upload',
    study_team: 'Investigators and sites',
};

const steps = ref(JSON.parse(JSON.stringify(props.modelValue ?? [])));
const active = ref(0);
const step = computed(() => steps.value[active.value]);
watch(steps, (value) => {
    emit('update:modelValue', JSON.parse(JSON.stringify(value)));
    emit('clearValidationErrors');
}, { deep: true });

function move(items, index, offset) {
    const [moved] = items.splice(index, 1);
    items.splice(index + offset, 0, moved);
}

function moveStep(offset) {
    move(steps.value, active.value, offset);
    active.value += offset;
}

function addStep() {
    steps.value.push({ title: '', fields: [] });
    active.value = steps.value.length - 1;
}

function removeStep() {
    steps.value.splice(active.value, 1);
    active.value = Math.max(0, Math.min(active.value, steps.value.length - 1));
}

function addField() {
    const keys = new Set(steps.value.flatMap(section => section.fields.map(field => field.key)));
    let serial = 1;
    while (keys.has(`field_${serial}`)) serial++;
    step.value.fields.push({ key: `field_${serial}`, label: '', type: 'text', required: false });
}

const isChoice = field => ['select', 'multiselect'].includes(field.type);

function earlierChoices(fieldIndex) {
    return [
        ...steps.value.slice(0, active.value).flatMap(section => section.fields),
        ...step.value.fields.slice(0, fieldIndex),
    ].filter(isChoice);
}

function updateType(field) {
    if (isChoice(field)) field.options ??= [];
    else delete field.options;
    if (field.type === 'file') field.max_files ??= 1;
    else delete field.max_files;
}

function updateCondition(field, sourceKey) {
    field.when = sourceKey ? { field: sourceKey, value: '' } : null;
}
</script>

<template>
    <div class="grid items-start gap-5 md:grid-cols-[minmax(12rem,0.45fr)_minmax(0,1fr)]">
        <div class="rounded-xl border border-line p-3">
            <p class="px-2 pb-2 text-sm font-semibold text-fg">Steps</p>
            <ol class="space-y-1">
                <li v-for="(section, index) in steps" :key="index">
                    <button type="button" :aria-current="index === active ? 'true' : undefined"
                        class="w-full rounded-lg px-3 py-2 text-left text-sm font-medium"
                        :class="index === active ? 'bg-primary-soft text-primary-strong' : 'text-fg hover:bg-muted'" @click="active = index">
                        {{ index + 1 }}. {{ section.title || 'Untitled step' }}
                    </button>
                </li>
            </ol>
            <button type="button" class="mt-3 inline-flex items-center gap-1.5 px-2 py-1 text-sm font-semibold text-primary-strong" @click="addStep"><Plus :size="16" /> Add step</button>
        </div>

        <div v-if="step" :key="active" class="min-w-0 space-y-4">
            <section class="flex flex-wrap items-end gap-3 rounded-xl border border-line p-4">
                <label class="min-w-0 grow text-sm font-semibold text-fg">Step title
                    <input v-model="step.title" maxlength="150" class="editor-control" />
                </label>
                <div class="flex gap-1">
                    <button type="button" class="icon-button" aria-label="Move step up" :disabled="active === 0" @click="moveStep(-1)"><ArrowUp :size="16" /></button>
                    <button type="button" class="icon-button" aria-label="Move step down" :disabled="active === steps.length - 1" @click="moveStep(1)"><ArrowDown :size="16" /></button>
                    <button type="button" class="icon-button" aria-label="Remove step" @click="removeStep"><Trash2 :size="16" /></button>
                </div>
            </section>

            <details v-for="(field, index) in step.fields" :key="field.key" class="rounded-xl border border-line p-4">
                <summary class="cursor-pointer text-sm font-semibold text-fg">
                    {{ field.label || 'Untitled field' }} <span class="ml-1 text-xs font-normal text-fg-muted">· {{ types[field.type] }}</span>
                </summary>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="text-sm font-semibold text-fg sm:col-span-2">Question or attachment label
                        <input v-model="field.label" maxlength="350" class="editor-control" />
                    </label>
                    <label class="text-sm font-semibold text-fg">Field type
                        <select v-model="field.type" class="editor-control" @change="updateType(field)">
                            <option v-for="(label, value) in types" :key="value" :value="value">{{ label }}</option>
                        </select>
                    </label>
                    <label v-if="field.type === 'file'" class="text-sm font-semibold text-fg">Maximum files
                        <input v-model.number="field.max_files" type="number" min="1" max="10" class="editor-control" />
                    </label>
                    <label class="text-sm font-semibold text-fg sm:col-span-2">Help text
                        <input v-model="field.hint" maxlength="500" class="editor-control" />
                    </label>
                    <label v-if="isChoice(field)" class="text-sm font-semibold text-fg sm:col-span-2">Choices, one per line
                        <textarea :value="field.options?.join('\n')" rows="4" class="editor-control"
                            @change="field.options = $event.target.value.split('\n').map(option => option.trim()).filter(Boolean)" />
                    </label>
                    <label class="text-sm font-semibold text-fg">Show when
                        <select :value="field.when?.field ?? ''" class="editor-control" @change="updateCondition(field, $event.target.value)">
                            <option value="">Always visible</option>
                            <option v-for="source in earlierChoices(index)" :key="source.key" :value="source.key">{{ source.label || source.key }}</option>
                        </select>
                    </label>
                    <label v-if="field.when" class="text-sm font-semibold text-fg">Selected answer
                        <select v-model="field.when.value" class="editor-control">
                            <option value="">Choose an answer</option>
                            <option v-for="option in earlierChoices(index).find(source => source.key === field.when.field)?.options" :key="option" :value="option">{{ option }}</option>
                        </select>
                    </label>
                    <label class="flex items-center gap-2 text-sm font-semibold text-fg sm:col-span-2">
                        <input v-model="field.required" type="checkbox" class="accent-primary" /> Required when visible
                    </label>
                    <div class="flex justify-end gap-1 sm:col-span-2">
                        <button type="button" class="icon-button" aria-label="Move field up" :disabled="index === 0" @click="move(step.fields, index, -1)"><ArrowUp :size="16" /></button>
                        <button type="button" class="icon-button" aria-label="Move field down" :disabled="index === step.fields.length - 1" @click="move(step.fields, index, 1)"><ArrowDown :size="16" /></button>
                        <button type="button" class="icon-button" aria-label="Remove field" @click="step.fields.splice(index, 1)"><Trash2 :size="16" /></button>
                    </div>
                </div>
            </details>
            <button type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-line px-3 py-2 text-sm font-semibold text-primary-strong" @click="addField"><Plus :size="16" /> Add field</button>
        </div>
    </div>
</template>

<style scoped>
@reference '../../../../../css/app.css';
.editor-control {
    @apply mt-1.5 block w-full rounded-lg border border-line bg-surface px-3 py-2 text-sm font-normal text-fg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20;
}
.icon-button {
    @apply rounded-lg p-2 text-fg-muted hover:bg-muted disabled:opacity-35;
}
</style>
