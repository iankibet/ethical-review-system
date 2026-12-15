<script setup>
import { computed, ref, watch } from 'vue';
import { deviceLogo } from '@/lib/activity';

const props = defineProps({
    kind: { type: String, required: true }, // os | browser
    name: String, // as stored on the log: "Windows", "OS X", "Chrome", …
});

// The real logo when we have one; the default slot (a generic icon) when we
// don't, or when the image can't load.
const failed = ref(false);
const logo = computed(() => deviceLogo(props.kind, props.name));
watch(() => props.name, () => { failed.value = false; });
</script>

<template>
    <img
        v-if="logo && !failed"
        :src="logo.src"
        :alt="name"
        :title="name"
        class="size-5 object-contain"
        :class="logo.class"
        @error="failed = true"
    >
    <slot v-else />
</template>
