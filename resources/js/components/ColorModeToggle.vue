<script setup>
import { useColorMode } from '@iankibetsh/sh-tailwind';
import { Monitor, Moon, Sun } from '@lucide/vue';

defineProps({
    // compact: one icon button that cycles; full: a three-way segmented control
    variant: { type: String, default: 'compact' },
});

const { mode, setMode } = useColorMode();
const options = [
    { value: 'light', label: 'Light', icon: Sun },
    { value: 'dark', label: 'Dark', icon: Moon },
    { value: 'system', label: 'System', icon: Monitor },
];
const next = { light: 'dark', dark: 'system', system: 'light' };
const current = () => options.find((option) => option.value === mode.value);
</script>

<template>
    <div v-if="variant === 'full'" class="grid grid-cols-3 gap-1 rounded-xl bg-muted p-1" role="radiogroup" aria-label="Colour mode">
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            role="radio"
            :aria-checked="mode === option.value"
            class="flex items-center justify-center gap-1.5 rounded-lg px-2 py-1.5 text-xs font-semibold transition"
            :class="mode === option.value ? 'bg-surface text-fg shadow-sm' : 'text-fg-muted hover:text-fg'"
            @click="setMode(option.value)"
        >
            <component :is="option.icon" :size="14" />
            {{ option.label }}
        </button>
    </div>
    <button
        v-else
        type="button"
        class="rounded-xl p-2.5 text-fg-muted transition hover:bg-muted hover:text-fg"
        :title="`Colour mode: ${current().label} (click to change)`"
        :aria-label="`Colour mode: ${current().label}. Switch to ${next[mode]}`"
        @click="setMode(next[mode])"
    >
        <component :is="current().icon" :size="20" />
    </button>
</template>
