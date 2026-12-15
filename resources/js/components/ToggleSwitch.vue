<script setup>
// Accessible on/off switch (role="switch").
defineProps({
    modelValue: Boolean,
    label: { type: String, required: true },
    disabled: Boolean,
});
const emit = defineEmits(['update:modelValue']);
</script>

<template>
    <button
        type="button"
        role="switch"
        :aria-checked="modelValue"
        :aria-label="label"
        :disabled="disabled"
        class="relative inline-flex h-5 w-9 shrink-0 cursor-pointer items-center rounded-full transition-colors focus:outline-none focus-visible:ring-4 focus-visible:ring-primary/25 disabled:cursor-not-allowed disabled:opacity-50"
        :class="modelValue ? 'bg-primary' : 'bg-line-strong'"
        @click="emit('update:modelValue', !modelValue)"
    >
        <span class="inline-block size-4 rounded-full bg-white shadow-sm transition-transform" :class="modelValue ? 'translate-x-[1.125rem]' : 'translate-x-0.5'" />
    </button>
</template>
