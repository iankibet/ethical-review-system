<script setup>
import { ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { moduleState, sameSelection } from '../permissions';
import PermissionNodes from './PermissionNodes.vue';
import TriCheckbox from './TriCheckbox.vue';

const props = defineProps({
    module: { type: Object, required: true },
    selected: { type: Array, required: true },
    saved: { type: Array, required: true },
    expanded: Boolean,
    query: { type: String, default: '' },
});
const emit = defineEmits(['change', 'toggle-expand']);

const total = computed(() => props.module.permissions.length);
const state = computed(() => moduleState(props.selected, props.module));
const dirty = computed(() => !sameSelection(props.selected, props.saved));
const percent = computed(() => (total.value ? Math.round((props.selected.length / total.value) * 100) : 0));
const panelId = computed(() => `module-${props.module.module}`);

const toggleAll = () => emit('change', state.value === 'all' ? [] : [...props.module.permissions]);
</script>

<template>
    <div :class="expanded ? 'bg-muted/40' : ''">
        <div class="flex items-center gap-3 px-4 py-2">
            <TriCheckbox :state="state" :label="`All ${module.label} permissions`" @toggle="toggleAll" />
            <button
                type="button"
                class="flex min-w-0 flex-1 items-center gap-3 py-1 text-left"
                :aria-expanded="expanded"
                :aria-controls="panelId"
                :title="module.description || undefined"
                @click="emit('toggle-expand')"
            >
                <ChevronRight :size="14" class="shrink-0 text-fg-subtle transition-transform" :class="expanded ? 'rotate-90' : ''" />
                <span class="truncate text-sm font-medium" :class="state === 'none' ? 'text-fg-muted' : 'text-fg'">{{ module.label }}</span>
                <span v-if="dirty" class="size-1.5 shrink-0 rounded-full bg-amber-500" title="Unsaved changes" />
                <span class="ml-auto flex shrink-0 items-center gap-2.5">
                    <span class="hidden h-1 w-16 overflow-hidden rounded-full bg-line sm:block">
                        <span class="block h-full rounded-full bg-primary transition-[width] duration-300" :style="{ width: `${percent}%` }" />
                    </span>
                    <span class="w-10 text-right text-xs tabular-nums text-fg-subtle">{{ selected.length }}/{{ total }}</span>
                </span>
            </button>
        </div>

        <div v-if="expanded" :id="panelId" class="pb-3 pl-[3.25rem] pr-4">
            <PermissionNodes :nodes="module.tree" :selected="selected" :query="query" @change="emit('change', $event)" />
        </div>
    </div>
</template>
