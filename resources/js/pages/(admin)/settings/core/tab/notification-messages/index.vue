<script setup>
import { shApis, shRepo } from '@iankibetsh/sh-core';
import { ChevronRight, LoaderCircle, Search } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { CHANNELS, messageName } from './channels';

const definitions = ref(null);
const search = ref('');

onMounted(async () => {
    try {
        const { data } = await shApis.doPost('admin/notifications:list');
        definitions.value = data.definitions ?? [];
    } catch (reason) {
        definitions.value = [];
        shRepo.showToast(reason.response?.data?.message ?? 'Unable to load notification messages', 'error');
    }
});

const visible = computed(() => {
    const q = search.value.trim().toLowerCase();
    return (definitions.value ?? []).filter((item) => !q || [item.slug, item.subject, messageName(item.slug)].some((text) => String(text).toLowerCase().includes(q)));
});
</script>

<template>
    <div class="mt-4 rounded-xl border border-line bg-surface">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-3 py-2">
            <p class="px-1 text-sm text-fg-muted">The messages the system sends. Open one to edit its text and channels.</p>
            <label class="relative w-full sm:w-60">
                <Search :size="14" class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-fg-subtle" />
                <input v-model="search" type="text" role="searchbox" placeholder="Search messages" class="w-full rounded-lg border border-line bg-surface py-1.5 pl-8 pr-3 text-sm text-fg outline-none placeholder:text-fg-subtle focus:border-primary">
            </label>
        </div>

        <div v-if="definitions === null" class="grid place-items-center py-14 text-fg-subtle"><LoaderCircle :size="22" class="animate-spin" /></div>
        <ul v-else class="divide-y divide-line">
            <li v-for="item in visible" :key="item.slug">
                <RouterLink :to="`/settings/core/tab/notification-messages/${item.slug}`" class="group flex items-center gap-4 px-4 py-3 transition hover:bg-primary-soft/40">
                    <span class="min-w-0 flex-1">
                        <span class="flex items-center gap-2">
                            <span class="font-medium text-fg group-hover:text-primary-strong">{{ messageName(item.slug) }}</span>
                            <span v-if="item.is_overridden" class="rounded-full bg-primary-soft px-1.5 py-0.5 text-[0.65rem] font-semibold uppercase tracking-wide text-primary-strong">Customised</span>
                        </span>
                        <span class="block truncate text-sm text-fg-muted">{{ item.subject }}</span>
                    </span>
                    <span class="hidden items-center gap-1.5 sm:flex" :aria-label="`Channels: ${CHANNELS.filter((c) => item.channels?.includes(c.key)).map((c) => c.label).join(', ')}`">
                        <component
                            :is="channel.icon"
                            v-for="channel in CHANNELS"
                            :key="channel.key"
                            :size="15"
                            :title="`${channel.label}: ${item.channels?.includes(channel.key) ? 'on' : 'off'}`"
                            :class="item.channels?.includes(channel.key) ? 'text-primary-strong' : 'text-fg-subtle opacity-35'"
                        />
                    </span>
                    <ChevronRight :size="16" class="shrink-0 text-fg-subtle transition group-hover:translate-x-0.5 group-hover:text-primary-strong" />
                </RouterLink>
            </li>
            <li v-if="!visible.length" class="px-4 py-10 text-center text-sm text-fg-muted">No messages match “{{ search }}”.</li>
        </ul>
    </div>
</template>
