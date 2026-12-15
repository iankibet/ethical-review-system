<script setup>
import StarterKit from '@tiptap/starter-kit';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import {
    Bold, Heading2, Italic, Link2, List, ListOrdered, Quote, Redo2, Strikethrough, Underline, Undo2, Unlink,
} from '@lucide/vue';
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';

// TipTap rich-text editor (v-model = HTML). Toolbar buttons use @mousedown.prevent
// so they never take focus (and the selection) away from the text. The server sanitizes to the same
// allow-list these tools produce (see App\Support\MailHtml).
const props = defineProps({
    modelValue: { type: String, default: '' },
    label: { type: String, required: true },
    disabled: Boolean,
});
const emit = defineEmits(['update:modelValue']);

const editor = useEditor({
    content: props.modelValue,
    editable: !props.disabled,
    extensions: [
        StarterKit.configure({
            heading: { levels: [2, 3] },
            codeBlock: false,
            horizontalRule: false,
            link: { openOnClick: false, autolink: true, defaultProtocol: 'https' },
        }),
    ],
    editorProps: {
        attributes: { class: 'rich-text min-h-40 px-4 py-3 text-sm text-fg outline-none', 'aria-label': props.label, role: 'textbox', 'aria-multiline': 'true' },
    },
    onUpdate: ({ editor: instance }) => emit('update:modelValue', instance.isEmpty ? '' : instance.getHTML()),
});

// external changes (reset to default, discard) replace the content
watch(() => props.modelValue, (value) => {
    if (editor.value && value !== editor.value.getHTML() && !(value === '' && editor.value.isEmpty)) {
        editor.value.commands.setContent(value || '', { emitUpdate: false });
    }
});
watch(() => props.disabled, (value) => editor.value?.setEditable(!value));
onBeforeUnmount(() => editor.value?.destroy());

// --- link -------------------------------------------------------------------------
const linkOpen = ref(false);
const linkUrl = ref('');
const linkInput = ref(null);
const openLink = async () => {
    linkUrl.value = editor.value?.getAttributes('link').href ?? '';
    linkOpen.value = true;
    await nextTick();
    linkInput.value?.focus();
};
const applyLink = () => {
    const chain = editor.value.chain().focus().extendMarkRange('link');
    linkUrl.value.trim() ? chain.setLink({ href: linkUrl.value.trim() }).run() : chain.unsetLink().run();
    linkOpen.value = false;
};

// placeholder chips insert at the caret
defineExpose({ insert: (text) => editor.value?.chain().focus().insertContent(text).run() });

const tools = [
    { icon: Bold, label: 'Bold', active: 'bold', run: (c) => c.toggleBold() },
    { icon: Italic, label: 'Italic', active: 'italic', run: (c) => c.toggleItalic() },
    { icon: Underline, label: 'Underline', active: 'underline', run: (c) => c.toggleUnderline() },
    { icon: Strikethrough, label: 'Strikethrough', active: 'strike', run: (c) => c.toggleStrike() },
    'divider',
    { icon: Heading2, label: 'Heading', active: ['heading', { level: 2 }], run: (c) => c.toggleHeading({ level: 2 }) },
    { icon: List, label: 'Bullet list', active: 'bulletList', run: (c) => c.toggleBulletList() },
    { icon: ListOrdered, label: 'Numbered list', active: 'orderedList', run: (c) => c.toggleOrderedList() },
    { icon: Quote, label: 'Quote', active: 'blockquote', run: (c) => c.toggleBlockquote() },
];
const isActive = (tool) => (Array.isArray(tool.active) ? editor.value?.isActive(...tool.active) : editor.value?.isActive(tool.active));
const run = (tool) => tool.run(editor.value.chain().focus()).run();
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-line-strong bg-surface transition focus-within:border-primary focus-within:ring-4 focus-within:ring-primary/10" :class="disabled ? 'opacity-60' : ''">
        <div v-if="editor" class="flex flex-wrap items-center gap-0.5 border-b border-line bg-muted/50 px-1.5 py-1" role="toolbar" :aria-label="`${label} formatting`">
            <template v-for="(tool, index) in tools" :key="index">
                <span v-if="tool === 'divider'" class="mx-1 h-5 w-px bg-line" />
                <button
                    v-else
                    type="button"
                    class="rounded-md p-1.5 transition"
                    :class="isActive(tool) ? 'bg-primary-soft text-primary-strong' : 'text-fg-muted hover:bg-muted hover:text-fg'"
                    :title="tool.label"
                    :aria-label="tool.label"
                    :aria-pressed="isActive(tool)"
                    :disabled="disabled"
                    @mousedown.prevent
                    @click="run(tool)"
                >
                    <component :is="tool.icon" :size="15" />
                </button>
            </template>
            <button type="button" class="rounded-md p-1.5 transition" :class="editor.isActive('link') ? 'bg-primary-soft text-primary-strong' : 'text-fg-muted hover:bg-muted hover:text-fg'" title="Link" aria-label="Link" :disabled="disabled" @mousedown.prevent @click="openLink">
                <Link2 :size="15" />
            </button>
            <span class="ml-auto flex">
                <button type="button" class="rounded-md p-1.5 text-fg-muted hover:bg-muted hover:text-fg disabled:opacity-40" title="Undo" aria-label="Undo" :disabled="disabled || !editor.can().undo()" @mousedown.prevent @click="editor.chain().focus().undo().run()"><Undo2 :size="15" /></button>
                <button type="button" class="rounded-md p-1.5 text-fg-muted hover:bg-muted hover:text-fg disabled:opacity-40" title="Redo" aria-label="Redo" :disabled="disabled || !editor.can().redo()" @mousedown.prevent @click="editor.chain().focus().redo().run()"><Redo2 :size="15" /></button>
            </span>
        </div>

        <div v-if="linkOpen" class="flex items-center gap-2 border-b border-line px-3 py-2">
            <input ref="linkInput" v-model="linkUrl" type="url" placeholder="https://example.com" class="min-w-0 flex-1 bg-transparent text-sm text-fg outline-none placeholder:text-fg-subtle" @keydown.enter.prevent="applyLink" @keydown.esc="linkOpen = false">
            <button v-if="editor?.isActive('link')" type="button" class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-fg-muted hover:bg-muted" @click="linkUrl = ''; applyLink()"><Unlink :size="13" /> Remove</button>
            <button type="button" class="rounded-md bg-primary px-2.5 py-1 text-xs font-semibold text-on-primary" @click="applyLink">Apply</button>
        </div>

        <EditorContent :editor="editor" />
    </div>
</template>
