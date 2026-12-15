<script setup>
import { shApis, shRepo, useUserStore } from '@iankibetsh/sh-core';
import { ArrowLeft, Braces, LoaderCircle, RotateCcw } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { onBeforeRouteLeave, useRoute } from 'vue-router';
import InlineEdit from '@/components/InlineEdit.vue';
import RichTextEditor from '@/components/RichTextEditor.vue';
import ToggleSwitch from '@/components/ToggleSwitch.vue';
import { CHANNELS, messageName } from './channels';
import { useBreadcrumbLabel } from '@/lib/pageMeta';

definePage({ meta: { title: 'Notification message' } });

// One notification message. Every field saves on its own (inline editors,
// channel switches); the email body is rich text with its own Save.
const route = useRoute();
const slug = route.params.slug;
const canEdit = useUserStore().isAllowedTo('settings.notification_messages.update');

const definition = ref(null);
const isOverridden = ref(false);
const loadError = ref(false);
const mailDraft = ref('');

const load = async () => {
    try {
        const { data } = await shApis.doPost('admin/notifications:get', { params: [slug] });
        definition.value = data.definition;
        isOverridden.value = Boolean(data.is_overridden);
        mailDraft.value = data.definition.mail ?? '';
    } catch {
        loadError.value = true;
    }
};
onMounted(load);
useBreadcrumbLabel(() => messageName(slug));

// --- saving -----------------------------------------------------------------------
const FIELDS = ['subject', 'mail', 'sms', 'whatsapp', 'channels', 'action_label', 'action_url'];
const saveBusy = ref('');

const persist = async (patch, label) => {
    saveBusy.value = label;
    const payload = Object.fromEntries(FIELDS.map((field) => [field, definition.value[field] ?? null]));
    try {
        const { data } = await shApis.doPost('admin/notifications:update', { params: [slug], ...payload, ...patch });
        // the server returns the sanitized body; other fields come back as stored
        const mail = patch.mail !== undefined ? data.definition.mail : definition.value.mail;
        definition.value = { ...definition.value, ...patch, ...data.definition, mail };
        if (patch.mail !== undefined) mailDraft.value = mail;
        isOverridden.value = true;
        shRepo.showToast(`${label} saved`);
    } catch (reason) {
        const errors = reason.response?.data?.errors;
        shRepo.showToast(errors ? Object.values(errors)[0][0] : (reason.response?.data?.message ?? `Couldn't save ${label.toLowerCase()}`), 'error');
        throw reason;
    } finally {
        saveBusy.value = '';
    }
};
const saveField = (field, label) => (value) => persist({ [field]: value }, label);

// --- channels ----------------------------------------------------------------------
const enabled = (key) => definition.value?.channels?.includes(key);
const toggleChannel = async (key, on) => {
    const channels = on ? [...definition.value.channels, key] : definition.value.channels.filter((item) => item !== key);
    const previous = definition.value.channels;
    definition.value.channels = channels; // optimistic
    try {
        await persist({ channels }, `${CHANNELS.find((c) => c.key === key).label} ${on ? 'on' : 'off'}`);
    } catch {
        definition.value.channels = previous;
    }
};

// --- email body -----------------------------------------------------------------
const mailDirty = computed(() => definition.value && mailDraft.value !== (definition.value.mail ?? ''));
const saveMail = () => persist({ mail: mailDraft.value }, 'Email body').catch(() => {});
const discardMail = () => { mailDraft.value = definition.value.mail ?? ''; };

// --- placeholders insert into whichever editor was focused last ---------------------
const editors = ref({});
const lastFocused = ref('mail');
const setEditor = (key) => (instance) => { if (instance) editors.value[key] = instance; };
// "name" -> "{name}" (a function: a literal `}}` would end the template mustache)
const token = (name) => `{${name}}`;
const insertPlaceholder = async (name) => {
    const text = token(name);
    if (editors.value[lastFocused.value]?.insert(text)) return;
    try {
        await navigator.clipboard.writeText(text);
        shRepo.showToast(`Copied ${text}`);
    } catch {
        shRepo.showToast(`Open a field, then click ${text} to insert it`, 'info');
    }
};

// --- reset ---------------------------------------------------------------------------
const reset = async () => {
    const result = await shRepo.confirmAction('Reset to default?', 'This replaces every field and channel with the shipped default.', {
        confirmButtonText: 'Reset', showLoaderOnConfirm: false,
    });
    if (!result.isConfirmed) return;
    try {
        await shApis.doPost('admin/notifications:reset', { params: [slug] });
        await load();
        shRepo.showToast('Reset to default');
    } catch (reason) {
        shRepo.showToast(reason.response?.data?.message ?? 'Unable to reset', 'error');
    }
};

// --- unsaved email body guard --------------------------------------------------------
onBeforeRouteLeave(async () => {
    if (!mailDirty.value) return true;
    const result = await shRepo.confirmAction('Discard email changes?', 'The email body has unsaved changes.', {
        confirmButtonText: 'Discard', cancelButtonText: 'Keep editing', showLoaderOnConfirm: false,
    });
    return Boolean(result.isConfirmed);
});
const beforeUnload = (event) => { if (mailDirty.value) event.preventDefault(); };
onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload));

const smsLength = (text) => {
    const length = (text ?? '').length;
    return `${length} characters · ${length <= 160 ? 1 : Math.ceil(length / 153)} SMS`;
};
</script>

<template>
    <div class="mt-4">
        <RouterLink to="/settings/core/tab/notification-messages" class="inline-flex items-center gap-1.5 text-xs font-medium text-fg-subtle transition hover:text-fg">
            <ArrowLeft :size="14" /> All notification messages
        </RouterLink>

        <div v-if="loadError" class="mt-4 rounded-xl border border-line bg-surface px-4 py-10 text-center text-sm text-fg-muted">This notification message doesn't exist.</div>
        <div v-else-if="!definition" class="grid min-h-60 place-items-center text-fg-subtle"><LoaderCircle :size="22" class="animate-spin" /></div>

        <div v-else class="mt-3 grid gap-4 lg:grid-cols-[minmax(0,1fr)_15rem]">
            <div class="min-w-0 space-y-4">
                <!-- header -->
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="flex items-center gap-2 text-lg font-semibold text-fg">
                            {{ messageName(slug) }}
                            <span class="rounded-full px-2 py-0.5 text-[0.65rem] font-semibold uppercase tracking-wide" :class="isOverridden ? 'bg-primary-soft text-primary-strong' : 'bg-muted text-fg-muted'">
                                {{ isOverridden ? 'Customised' : 'Default' }}
                            </span>
                        </h2>
                        <code class="font-mono text-xs text-fg-subtle">{{ slug }}</code>
                    </div>
                    <button v-if="isOverridden && canEdit" type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-line px-2.5 py-1.5 text-xs font-semibold text-fg-muted transition hover:border-line-strong hover:text-fg" @click="reset">
                        <RotateCcw :size="14" /> Reset to default
                    </button>
                </div>

                <!-- channels -->
                <section class="rounded-xl border border-line bg-surface">
                    <h3 class="border-b border-line px-4 py-2.5 text-xs font-bold uppercase tracking-[0.14em] text-fg-subtle">Channels</h3>
                    <ul class="divide-y divide-line">
                        <li v-for="channel in CHANNELS" :key="channel.key" class="flex items-center gap-3 px-4 py-2.5">
                            <component :is="channel.icon" :size="17" :class="enabled(channel.key) ? 'text-primary-strong' : 'text-fg-subtle'" />
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium text-fg">{{ channel.label }}</span>
                                <span class="block text-xs text-fg-muted">{{ channel.description }}</span>
                            </span>
                            <ToggleSwitch
                                :model-value="enabled(channel.key)"
                                :label="`Send by ${channel.label}`"
                                :disabled="!canEdit || Boolean(saveBusy) || (enabled(channel.key) && definition.channels.length === 1)"
                                :title="enabled(channel.key) && definition.channels.length === 1 ? 'At least one channel must stay on' : undefined"
                                @update:model-value="toggleChannel(channel.key, $event)"
                            />
                        </li>
                    </ul>
                </section>

                <!-- email -->
                <section class="rounded-xl border border-line bg-surface" :class="enabled('mail') || enabled('database') ? '' : 'opacity-60'">
                    <div class="flex items-center justify-between border-b border-line px-4 py-2.5">
                        <h3 class="text-xs font-bold uppercase tracking-[0.14em] text-fg-subtle">Email &amp; in-app</h3>
                        <span v-if="!enabled('mail') && !enabled('database')" class="text-xs text-fg-subtle">Both channels are off</span>
                    </div>
                    <div class="space-y-4 p-4">
                        <div @focusin="lastFocused = 'subject'">
                            <p class="mb-1 px-2 text-xs font-medium text-fg-subtle">Subject</p>
                            <InlineEdit :ref="setEditor('subject')" label="Subject" :value="definition.subject" required :maxlength="255" :disabled="!canEdit" :save="saveField('subject', 'Subject')" />
                        </div>

                        <div @focusin="lastFocused = 'mail'">
                            <p class="mb-1.5 px-2 text-xs font-medium text-fg-subtle">Body</p>
                            <RichTextEditor :ref="setEditor('mail')" v-model="mailDraft" label="Email body" :disabled="!canEdit" />
                            <div v-if="mailDirty" class="mt-2 flex items-center justify-end gap-2">
                                <span class="mr-auto text-xs text-amber-700 dark:text-amber-300">Unsaved changes</span>
                                <button type="button" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-fg-muted hover:bg-muted hover:text-fg" @click="discardMail">Discard</button>
                                <button type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-on-primary hover:bg-primary-hover disabled:opacity-60" :disabled="saveBusy === 'Email body' || !mailDraft" @click="saveMail">
                                    <LoaderCircle v-if="saveBusy === 'Email body'" :size="13" class="animate-spin" />
                                    Save body
                                </button>
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <div @focusin="lastFocused = 'action_label'">
                                <p class="mb-1 px-2 text-xs font-medium text-fg-subtle">Button text</p>
                                <InlineEdit :ref="setEditor('action_label')" label="Button text" :value="definition.action_label" placeholder="No button" :maxlength="120" :disabled="!canEdit" :save="saveField('action_label', 'Button text')" />
                            </div>
                            <div @focusin="lastFocused = 'action_url'">
                                <p class="mb-1 px-2 text-xs font-medium text-fg-subtle">Button link</p>
                                <InlineEdit :ref="setEditor('action_url')" label="Button link" :value="definition.action_url" placeholder="/path or https://…" :maxlength="255" :disabled="!canEdit" :save="saveField('action_url', 'Button link')" />
                            </div>
                        </div>
                    </div>
                </section>

                <!-- text channels -->
                <section class="rounded-xl border border-line bg-surface">
                    <h3 class="border-b border-line px-4 py-2.5 text-xs font-bold uppercase tracking-[0.14em] text-fg-subtle">Text messages</h3>
                    <div class="space-y-4 p-4">
                        <div :class="enabled('sms') ? '' : 'opacity-60'" @focusin="lastFocused = 'sms'">
                            <p class="mb-1 flex justify-between px-2 text-xs font-medium text-fg-subtle"><span>SMS</span><span v-if="!enabled('sms')">Channel off</span></p>
                            <InlineEdit :ref="setEditor('sms')" label="SMS" multiline :value="definition.sms" placeholder="No SMS text" :maxlength="1000" :disabled="!canEdit" :save="saveField('sms', 'SMS')">
                                <template #hint="{ value }">{{ smsLength(value) }} · ⌘/Ctrl + Enter to save</template>
                            </InlineEdit>
                        </div>
                        <div :class="enabled('whatsapp') ? '' : 'opacity-60'" @focusin="lastFocused = 'whatsapp'">
                            <p class="mb-1 flex justify-between px-2 text-xs font-medium text-fg-subtle"><span>WhatsApp</span><span v-if="!enabled('whatsapp')">Channel off</span></p>
                            <InlineEdit :ref="setEditor('whatsapp')" label="WhatsApp" multiline :value="definition.whatsapp" placeholder="No WhatsApp text" :maxlength="2000" :disabled="!canEdit" :save="saveField('whatsapp', 'WhatsApp')" />
                        </div>
                    </div>
                </section>
            </div>

            <!-- placeholders -->
            <aside class="lg:sticky lg:top-24 lg:self-start">
                <div class="rounded-xl border border-line bg-surface p-4">
                    <h3 class="flex items-center gap-1.5 text-xs font-bold uppercase tracking-[0.14em] text-fg-subtle"><Braces :size="14" /> Placeholders</h3>
                    <p class="mt-1.5 text-xs leading-5 text-fg-muted">Filled in when the message is sent. Click one to insert it into the field you're editing.</p>
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        <button
                            v-for="name in definition.placeholders"
                            :key="name"
                            type="button"
                            class="rounded-md border border-line bg-muted px-2 py-1 font-mono text-xs text-fg transition hover:border-primary/40 hover:bg-primary-soft hover:text-primary-strong"
                            @mousedown.prevent
                            @click="insertPlaceholder(name)"
                        >
                            {{ token(name) }}
                        </button>
                        <p v-if="!definition.placeholders?.length" class="text-xs text-fg-subtle">This message has no placeholders.</p>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</template>
