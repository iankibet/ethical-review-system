<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ChevronsLeft, ChevronsRight } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { menuGroups } from '../navigation/menu';
import BrandMark from './BrandMark.vue';
import SidebarItem from './SidebarItem.vue';

defineProps({
    // desktop icon rail
    collapsed: Boolean,
    // rendered inside the mobile drawer (no collapse control)
    mobile: Boolean,
});
const emit = defineEmits(['navigate', 'toggle-collapse']);

const route = useRoute();
const userStore = useUserStore();

const canView = (item) => !item.permission || userStore.isAllowedTo(item.permission);

// Give every item a stable key (its label path) and drop what the user can't
// see; a parent with no visible children disappears with them.
const prepare = (items, parentKey = '') => items.flatMap((item) => {
    if (!canView(item)) return [];
    const key = parentKey ? `${parentKey}/${item.label}` : item.label;
    if (!item.children) return [{ ...item, key }];
    const children = prepare(item.children, key);
    return children.length ? [{ ...item, key, children }] : [];
});

const groups = computed(() => menuGroups
    .map((group) => ({ ...group, items: prepare(group.items) }))
    .filter((group) => group.items.length));

const pathActive = (path) => Boolean(path) && (route.path === path || route.path.startsWith(`${path}/`));
// longest matching path wins, so /notifications/all doesn't also light up /notifications
const leaves = (items) => items.flatMap((item) => (item.children ? leaves(item.children) : [item]));
const activeLeaf = computed(() => leaves(groups.value.flatMap((group) => group.items))
    .filter((item) => pathActive(item.path))
    .sort((a, b) => b.path.length - a.path.length)[0]);
// an item is active if it is the active page or one of its ancestors
const isActive = (item) => Boolean(activeLeaf.value) && (item.key === activeLeaf.value.key || activeLeaf.value.key.startsWith(`${item.key}/`));

// Open parents behave like an accordion and close themselves:
//  - navigating leaves only the branch holding the current page open
//  - opening a parent closes its siblings (and their sub-branches)
const open = ref(new Set());
const ancestorsOf = (key) => {
    const parts = key.split('/');
    return parts.slice(0, -1).map((_, index) => parts.slice(0, index + 1).join('/'));
};
const parentOf = (key) => key.split('/').slice(0, -1).join('/');
const toggle = (key) => {
    if (open.value.has(key)) {
        open.value = new Set([...open.value].filter((item) => item !== key && !item.startsWith(`${key}/`)));
        return;
    }
    const keep = [...open.value].filter((item) => item === parentOf(key) || ancestorsOf(key).includes(item));
    open.value = new Set([...keep, key]);
};
watch(() => route.fullPath, () => {
    open.value = new Set(activeLeaf.value ? ancestorsOf(activeLeaf.value.key) : []);
}, { immediate: true });

// --- collapsed rail: children open in a flyout next to the icon --------------
const flyout = ref(null); // { item, top }
let closeTimer = null;
const showFlyout = (item, event) => {
    clearTimeout(closeTimer);
    if (!item.children) {
        flyout.value = null;
        return;
    }
    flyout.value = { item, top: event.currentTarget.getBoundingClientRect().top };
};
const hideFlyout = () => {
    clearTimeout(closeTimer);
    closeTimer = setTimeout(() => { flyout.value = null; }, 150);
};
const keepFlyout = () => clearTimeout(closeTimer);
</script>

<template>
    <div class="flex h-full flex-col">
        <div class="flex h-18 shrink-0 items-center px-4" :class="collapsed && !mobile ? 'justify-center' : 'justify-between'">
            <BrandMark to="/" :icon-only="collapsed && !mobile" />
        </div>

        <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-4" aria-label="Primary navigation">
            <div v-for="group in groups" :key="group.label">
                <!-- full sidebar -->
                <template v-if="!collapsed || mobile">
                    <p class="px-3 pb-2 text-[0.68rem] font-bold uppercase tracking-[0.18em] text-fg-subtle">{{ group.label }}</p>
                    <ul class="space-y-1">
                        <SidebarItem
                            v-for="item in group.items"
                            :key="item.key"
                            :item="item"
                            :open="open"
                            :is-active="isActive"
                            @toggle="toggle"
                            @navigate="emit('navigate')"
                        />
                    </ul>
                </template>

                <!-- icon rail -->
                <template v-else>
                    <div class="mx-auto mb-2 h-px w-6 bg-line" aria-hidden="true" />
                    <ul class="space-y-1">
                        <li v-for="item in group.items" :key="item.key" @mouseenter="showFlyout(item, $event)" @mouseleave="hideFlyout" @focusin="showFlyout(item, $event)">
                            <RouterLink
                                v-if="!item.children"
                                :to="item.path"
                                class="flex justify-center rounded-xl py-2.5 transition"
                                :class="isActive(item) ? 'bg-primary-soft text-primary-strong' : 'text-fg-muted hover:bg-muted hover:text-fg'"
                                :title="item.label"
                                :aria-current="isActive(item) ? 'page' : undefined"
                            >
                                <component :is="item.icon" :size="19" />
                            </RouterLink>
                            <button
                                v-else
                                type="button"
                                class="flex w-full justify-center rounded-xl py-2.5 transition"
                                :class="isActive(item) || flyout?.item.key === item.key ? 'bg-primary-soft text-primary-strong' : 'text-fg-muted hover:bg-muted hover:text-fg'"
                                :aria-label="`${item.label} menu`"
                                :aria-expanded="flyout?.item.key === item.key"
                                @click="flyout?.item.key === item.key ? (flyout = null) : showFlyout(item, $event)"
                            >
                                <component :is="item.icon" :size="19" />
                            </button>
                        </li>
                    </ul>
                </template>
            </div>
        </nav>

        <!-- flyout: fixed so the scrolling nav can't clip it -->
        <div
            v-if="flyout && collapsed && !mobile"
            class="fixed left-[5.5rem] z-50 w-60 rounded-2xl border border-line bg-surface p-2 shadow-2xl shadow-black/15"
            :style="{ top: `${Math.max(8, flyout.top - 8)}px` }"
            @mouseenter="keepFlyout"
            @mouseleave="hideFlyout"
        >
            <p class="px-3 pb-1.5 pt-1 text-xs font-bold uppercase tracking-[0.14em] text-fg-subtle">{{ flyout.item.label }}</p>
            <ul class="space-y-0.5">
                <SidebarItem
                    v-for="child in flyout.item.children"
                    :key="child.key"
                    :item="child"
                    :depth="1"
                    :open="open"
                    :is-active="isActive"
                    @toggle="toggle"
                    @navigate="flyout = null; emit('navigate')"
                />
            </ul>
        </div>

        <div v-if="!mobile" class="shrink-0 border-t border-line p-3">
            <button
                type="button"
                class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-fg-subtle transition hover:bg-muted hover:text-fg"
                :class="collapsed ? 'justify-center px-0' : ''"
                :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                @click="emit('toggle-collapse')"
            >
                <ChevronsRight v-if="collapsed" :size="18" />
                <template v-else><ChevronsLeft :size="18" /> Collapse</template>
            </button>
        </div>
    </div>
</template>
