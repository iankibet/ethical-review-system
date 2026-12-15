<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import BrandMark from '../components/BrandMark.vue';
import ColorModeToggle from '../components/ColorModeToggle.vue';
import { appName } from '../lib/app';

// Sign-in / registration shell. Each guest route sets
// meta.heading = { eyebrow, title, description } and optionally
// meta.switch = { prompt, label, to } for the link under the card.
const route = useRoute();
const heading = computed(() => route.meta.heading ?? {});
const switchLink = computed(() => route.meta.switch);
const switchTarget = computed(() => route.query.redirect === '/reviewer-invitation'
    ? { path: switchLink.value.to, query: { redirect: '/reviewer-invitation' } }
    : switchLink.value.to);

onMounted(() => document.body.classList.add('guest-auth'));
onBeforeUnmount(() => document.body.classList.remove('guest-auth'));

</script>

<template>
    <div class="min-h-screen bg-canvas lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
        <!-- brand panel -->
        <section class="relative hidden overflow-hidden bg-primary lg:flex lg:flex-col lg:justify-between lg:p-14">
            <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_20%_15%,rgb(255_255_255/0.18),transparent_45%),radial-gradient(circle_at_85%_90%,var(--color-secondary),transparent_55%)] opacity-90" />
            <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(to_right,rgb(255_255_255/0.06)_1px,transparent_1px),linear-gradient(to_bottom,rgb(255_255_255/0.06)_1px,transparent_1px)] bg-[size:48px_48px]" />

            <BrandMark to="/" inverted class="relative text-lg" />

            <div class="relative max-w-lg text-on-primary">
                <h2 class="text-4xl font-semibold leading-[1.1] tracking-tight xl:text-5xl">Research ethics review</h2>
                <p class="mt-5 max-w-md leading-7">Submit a study, respond to requests from the Secretariat, and access the committee’s decision.</p>
            </div>

            <p class="relative text-sm text-on-primary opacity-70">© {{ new Date().getFullYear() }} {{ appName }}</p>
        </section>

        <!-- form side -->
        <section class="flex min-h-screen flex-col px-5 py-6 sm:px-10">
            <div class="flex items-center justify-between">
                <BrandMark to="/" class="lg:invisible" />
                <ColorModeToggle />
            </div>

            <div class="flex flex-1 items-center justify-center py-10">
                <div class="w-full max-w-md">
                    <p v-if="heading.eyebrow" class="text-xs font-bold uppercase tracking-[0.22em] text-primary-strong">{{ heading.eyebrow }}</p>
                    <h1 class="mt-3 text-3xl font-semibold tracking-[-0.03em] text-fg sm:text-4xl">{{ heading.title }}</h1>
                    <p v-if="heading.description" class="mt-3 leading-7 text-fg-muted">{{ heading.description }}</p>

                    <div class="mt-8 rounded-3xl border border-line bg-surface p-6 shadow-[0_24px_70px_-40px_rgb(0_0_0/0.45)] sm:p-8">
                        <slot />
                    </div>

                    <p v-if="switchLink" class="mt-7 text-center text-sm text-fg-muted">
                        {{ switchLink.prompt }}
                        <RouterLink :to="switchTarget" class="font-semibold text-primary-strong hover:text-primary">{{ switchLink.label }}</RouterLink>
                    </p>
                </div>
            </div>
        </section>
    </div>
</template>
