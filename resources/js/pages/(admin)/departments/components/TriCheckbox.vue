<script setup>
// Native checkbox with a third, "partly granted" state.
defineProps({
    state: { type: String, default: 'none' }, // all | partial | none
    label: { type: String, required: true },
    size: { type: String, default: 'md' }, // sm | md
});
defineEmits(['toggle']);
</script>

<template>
    <input
        type="checkbox"
        class="shrink-0 cursor-pointer rounded accent-primary"
        :class="size === 'sm' ? 'size-3.5' : 'size-4'"
        :checked="state === 'all'"
        :indeterminate="state === 'partial'"
        :aria-checked="state === 'partial' ? 'mixed' : state === 'all'"
        :aria-label="label"
        @click.stop
        @change="$emit('toggle')"
    >
</template>
