<script setup>
import { appInitials, appName } from '../lib/app';

defineProps({
    to: { type: String, default: '/' },
    // hide the name (collapsed sidebar)
    iconOnly: Boolean,
    // inverted: on a dark/brand background
    inverted: Boolean,
});
</script>

<template>
    <RouterLink :to="to" class="flex min-w-0 items-center gap-3 font-semibold tracking-tight" :class="inverted ? 'text-white' : 'text-fg'">
        <span
            class="grid size-10 shrink-0 place-items-center rounded-xl text-sm font-black shadow-sm"
            :class="inverted ? 'bg-white/15 text-white ring-1 ring-white/25' : 'bg-primary text-on-primary'"
        >
            {{ appInitials }}
        </span>
        <span v-if="!iconOnly" class="truncate">{{ appName }}</span>
    </RouterLink>
</template>
