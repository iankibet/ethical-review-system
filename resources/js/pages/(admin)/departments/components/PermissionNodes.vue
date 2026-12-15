<script setup>
import { computed } from 'vue';
import { descendantsOf, matches, nodeMatches, nodeState, toggleNode } from '../permissions';
import TriCheckbox from './TriCheckbox.vue';

defineOptions({ name: 'PermissionNodes' });

const props = defineProps({
    nodes: { type: Array, required: true },
    selected: { type: Array, required: true },
    query: { type: String, default: '' },
});
const emit = defineEmits(['change']);

// leaves wrap as compact chips; nodes with children become an indented sub-list
const leaves = computed(() => props.nodes.filter((node) => !node.children.length));
const groups = computed(() => props.nodes.filter((node) => node.children.length));

const toggle = (node) => emit('change', toggleNode(props.selected, node));
const hit = (node) => props.query && (matches(node.label, props.query) || matches(node.slug, props.query));
const dimmed = (node) => props.query && !nodeMatches(node, props.query);
const tooltip = (node) => [node.description, node.slug].filter(Boolean).join(' — ');
const grantedIn = (node) => [node.slug, ...descendantsOf(node)].filter((slug) => props.selected.includes(slug)).length;
</script>

<template>
    <div class="space-y-2">
        <div v-if="leaves.length" class="flex flex-wrap gap-1.5">
            <label
                v-for="node in leaves"
                :key="node.slug"
                :title="tooltip(node)"
                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border px-2 py-1 text-xs font-medium transition select-none"
                :class="[
                    selected.includes(node.slug) ? 'border-primary/40 bg-primary-soft text-primary-strong' : 'border-line text-fg-muted hover:border-line-strong hover:text-fg',
                    hit(node) ? 'ring-2 ring-primary/40' : '',
                    dimmed(node) ? 'opacity-40' : '',
                ]"
            >
                <TriCheckbox size="sm" :state="selected.includes(node.slug) ? 'all' : 'none'" :label="node.label" @toggle="toggle(node)" />
                {{ node.label }}
            </label>
        </div>

        <!-- multi-level: a permission with its own sub-permissions -->
        <div v-for="node in groups" :key="node.slug" :class="dimmed(node) ? 'opacity-40' : ''">
            <label class="inline-flex cursor-pointer items-center gap-2 rounded-md py-0.5 text-xs font-semibold text-fg" :class="hit(node) ? 'ring-2 ring-primary/40' : ''" :title="tooltip(node)">
                <TriCheckbox size="sm" :state="nodeState(selected, node)" :label="`${node.label} and everything under it`" @toggle="toggle(node)" />
                {{ node.label }}
                <span class="font-normal text-fg-subtle">{{ grantedIn(node) }}/{{ descendantsOf(node).length + 1 }}</span>
            </label>
            <div class="ml-[0.4375rem] mt-1.5 border-l border-line pl-4">
                <PermissionNodes :nodes="node.children" :selected="selected" :query="query" @change="emit('change', $event)" />
            </div>
        </div>
    </div>
</template>
