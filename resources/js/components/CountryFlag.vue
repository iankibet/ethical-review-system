<script setup>
import { computed, ref } from 'vue';
import { countryName } from '../lib/activity';

const props = defineProps({
    code: String, // ISO 3166-1 alpha-2, e.g. "KE"
    size: { type: String, default: 'sm' }, // sm | lg
});

// SVG flag from flagcdn; falls back to the emoji flag if the image can't load
const failed = ref(false);
const iso = computed(() => props.code?.toLowerCase());
const emoji = computed(() => [...(props.code ?? '').toUpperCase()].map((c) => String.fromCodePoint(127397 + c.charCodeAt(0))).join(''));
const box = computed(() => (props.size === 'lg' ? 'h-9 w-12 rounded-md' : 'h-3.5 w-5 rounded-[3px]'));
</script>

<template>
    <span v-if="code" class="inline-flex shrink-0" :title="countryName(code)">
        <img
            v-if="!failed"
            :src="`https://flagcdn.com/${iso}.svg`"
            :alt="countryName(code)"
            loading="lazy"
            :class="[box, 'object-cover shadow-sm ring-1 ring-black/10']"
            @error="failed = true"
        >
        <span v-else :class="size === 'lg' ? 'text-4xl leading-none' : 'text-base leading-none'">{{ emoji }}</span>
    </span>
</template>
