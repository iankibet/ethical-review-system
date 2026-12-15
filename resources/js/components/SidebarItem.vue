<script setup>
import { ChevronRight } from '@lucide/vue';
import { computed } from 'vue';

// One menu entry, recursive: a link, or a parent that toggles its children.
// depth 0 = top-level item (with icon); 1 and 2 = nested, lighter styles.
defineOptions({ name: 'SidebarItem' });

const props = defineProps({
    item: { type: Object, required: true },
    depth: { type: Number, default: 0 },
    open: { type: Object, required: true },        // Set of open item keys
    isActive: { type: Function, required: true },  // (item) => bool, true for ancestors of the current page too
});
const emit = defineEmits(['toggle', 'navigate']);

const hasChildren = computed(() => props.item.children?.length > 0);
const expanded = computed(() => props.open.has(props.item.key));
const active = computed(() => props.isActive(props.item));
const panelId = computed(() => `menu-${props.item.key.replace(/[^a-z0-9]+/gi, '-')}`);

const rowClass = computed(() => {
    if (props.depth === 0) {
        return [
            'gap-3 px-3 py-2.5 text-sm font-semibold',
            active.value && !hasChildren.value ? 'bg-primary-soft text-primary-strong' : active.value ? 'text-fg' : 'text-fg-muted hover:bg-muted hover:text-fg',
        ];
    }
    return [
        'gap-2 px-3 py-1.5 font-medium',
        props.depth === 1 ? 'text-sm' : 'text-[0.8125rem]',
        active.value && !hasChildren.value ? 'bg-primary-soft text-primary-strong' : active.value ? 'text-fg' : 'text-fg-muted hover:bg-muted hover:text-fg',
    ];
});
</script>

<template>
    <li>
        <button
            v-if="hasChildren"
            type="button"
            class="flex w-full items-center rounded-xl text-left transition"
            :class="rowClass"
            :aria-expanded="expanded"
            :aria-controls="panelId"
            @click="emit('toggle', item.key)"
        >
            <component :is="item.icon" v-if="depth === 0 && item.icon" :size="19" class="shrink-0" />
            <span class="flex-1 truncate">{{ item.label }}</span>
            <ChevronRight :size="15" class="shrink-0 text-fg-subtle transition-transform duration-200" :class="expanded ? 'rotate-90' : ''" />
        </button>
        <RouterLink
            v-else
            :to="item.path"
            class="relative flex items-center rounded-xl transition"
            :class="rowClass"
            :aria-current="active ? 'page' : undefined"
            @click="emit('navigate')"
        >
            <span v-if="active && depth === 0" class="absolute inset-y-2 left-0 w-1 rounded-r-full bg-primary" aria-hidden="true" />
            <component :is="item.icon" v-if="depth === 0 && item.icon" :size="19" class="shrink-0" />
            <span class="truncate">{{ item.label }}</span>
        </RouterLink>

        <ul
            v-if="hasChildren && expanded"
            :id="panelId"
            class="mt-0.5 space-y-0.5 border-l border-line"
            :class="depth === 0 ? 'ml-[1.3rem] pl-2' : 'ml-3 pl-2'"
        >
            <SidebarItem
                v-for="child in item.children"
                :key="child.key"
                :item="child"
                :depth="depth + 1"
                :open="open"
                :is-active="isActive"
                @toggle="emit('toggle', $event)"
                @navigate="emit('navigate')"
            />
        </ul>
    </li>
</template>
