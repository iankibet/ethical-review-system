<script setup>
import { Check, Pencil, X } from '@lucide/vue';
import { nextTick, ref } from 'vue';

// Shows a value; click to edit it in place. Enter saves (Cmd/Ctrl+Enter when
// multiline), Escape cancels. `save` is awaited, so the parent can persist.
const props = defineProps({
    value: { type: String, default: '' },
    label: { type: String, required: true },
    multiline: Boolean,
    placeholder: { type: String, default: 'Not set' },
    maxlength: { type: Number, default: null },
    required: Boolean,
    disabled: Boolean,
    save: { type: Function, required: true },
});
defineExpose({ insert: (text) => insert(text) });

const editing = ref(false);
const draft = ref('');
const saving = ref(false);
const field = ref(null);

const start = async () => {
    if (props.disabled) return;
    draft.value = props.value ?? '';
    editing.value = true;
    await nextTick();
    field.value?.focus();
};
const cancel = () => { editing.value = false; };
const commit = async () => {
    if (props.required && !draft.value.trim()) return;
    if (draft.value === props.value) { editing.value = false; return; }
    saving.value = true;
    try {
        await props.save(draft.value);
        editing.value = false;
    } finally {
        saving.value = false;
    }
};
const onKey = (event) => {
    if (event.key === 'Escape') cancel();
    if (event.key === 'Enter' && (!props.multiline || event.metaKey || event.ctrlKey)) {
        event.preventDefault();
        commit();
    }
};
// placeholder chips insert at the caret
const insert = (text) => {
    const el = field.value;
    if (!editing.value || !el) return false;
    const start = el.selectionStart ?? draft.value.length;
    const end = el.selectionEnd ?? start;
    draft.value = draft.value.slice(0, start) + text + draft.value.slice(end);
    nextTick(() => { el.focus(); el.setSelectionRange(start + text.length, start + text.length); });
    return true;
};
</script>

<template>
    <div>
        <button
            v-if="!editing"
            type="button"
            class="group flex w-full items-start gap-2 rounded-lg px-2 py-1.5 text-left text-sm transition"
            :class="disabled ? 'cursor-default' : 'hover:bg-muted'"
            :aria-label="`Edit ${label}`"
            @click="start"
        >
            <span class="min-w-0 flex-1 whitespace-pre-wrap break-words" :class="value ? 'text-fg' : 'italic text-fg-subtle'">{{ value || placeholder }}</span>
            <Pencil v-if="!disabled" :size="14" class="mt-0.5 shrink-0 text-fg-subtle opacity-0 transition group-hover:opacity-100" />
        </button>

        <div v-else class="rounded-lg border border-primary/50 bg-surface ring-4 ring-primary/10">
            <textarea
                v-if="multiline"
                ref="field"
                v-model="draft"
                rows="3"
                :maxlength="maxlength"
                :aria-label="label"
                class="block w-full resize-y rounded-t-lg bg-transparent px-2.5 py-2 text-sm text-fg outline-none"
                @keydown="onKey"
            />
            <input
                v-else
                ref="field"
                v-model="draft"
                type="text"
                :maxlength="maxlength"
                :aria-label="label"
                class="block w-full rounded-t-lg bg-transparent px-2.5 py-2 text-sm text-fg outline-none"
                @keydown="onKey"
            >
            <div class="flex items-center justify-between gap-2 border-t border-line px-2 py-1.5">
                <span class="text-[0.7rem] text-fg-subtle">
                    <slot name="hint" :value="draft">{{ multiline ? '⌘/Ctrl + Enter to save' : 'Enter to save' }} · Esc to cancel</slot>
                </span>
                <span class="flex gap-1">
                    <button type="button" class="rounded-md p-1 text-fg-subtle hover:bg-muted hover:text-fg" aria-label="Cancel" @click="cancel"><X :size="15" /></button>
                    <button type="button" class="inline-flex items-center gap-1 rounded-md bg-primary px-2 py-1 text-xs font-semibold text-on-primary disabled:opacity-50" :disabled="saving || (required && !draft.trim())" @click="commit">
                        <Check :size="13" /> {{ saving ? 'Saving…' : 'Save' }}
                    </button>
                </span>
            </div>
        </div>
    </div>
</template>
