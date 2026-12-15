<script setup>
import { formatDate, useUserStore } from '@iankibetsh/sh-core';
import { ArrowRight, Bell, CheckCheck, LockKeyhole, UserRound } from '@lucide/vue';
import { computed } from 'vue';
import { appName } from '@/lib/app';
import { useNotificationStore } from '@/stores/notifications';

// Client (non-admin) landing page.
const userStore = useUserStore();
const notifications = useNotificationStore();
const firstName = computed(() => userStore.user?.name?.split(/\s+/)[0] ?? 'there');
const greeting = computed(() => {
    const hour = new Date().getHours();
    return hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening';
});
const recent = computed(() => notifications.unread.slice(0, 4));

const shortcuts = [
    { title: 'Your profile', text: 'Update your name and phone number.', to: '/profile', icon: UserRound },
    { title: 'Sign-in & security', text: 'Change your password.', to: '/profile', icon: LockKeyhole },
    { title: 'Notifications', text: 'Everything we have sent you.', to: '/notifications/all', icon: Bell },
];
</script>

<template>
    <section>
        <div class="relative overflow-hidden rounded-3xl bg-primary px-6 py-10 text-on-primary sm:px-10">
            <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_90%_10%,var(--color-secondary),transparent_45%)] opacity-70" />
            <p class="relative text-sm font-semibold uppercase tracking-[0.2em] opacity-80">{{ appName }}</p>
            <h1 class="relative mt-3 text-3xl font-semibold tracking-[-0.03em] sm:text-4xl">{{ greeting }}, {{ firstName }}.</h1>
            <p class="relative mt-3 max-w-xl leading-7 opacity-90">Here's a quick view of your account.</p>
        </div>

        <div class="mt-8 grid gap-4 md:grid-cols-3">
            <RouterLink
                v-for="item in shortcuts"
                :key="item.title"
                :to="item.to"
                class="group rounded-2xl border border-line bg-surface p-5 transition hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-lg hover:shadow-black/5"
            >
                <span class="grid size-11 place-items-center rounded-xl bg-primary-soft text-primary-strong"><component :is="item.icon" :size="20" /></span>
                <p class="mt-4 flex items-center gap-1.5 font-semibold text-fg">
                    {{ item.title }}
                    <ArrowRight :size="16" class="text-fg-subtle transition group-hover:translate-x-0.5 group-hover:text-primary" />
                </p>
                <p class="mt-1 text-sm leading-6 text-fg-muted">{{ item.text }}</p>
            </RouterLink>
        </div>

        <div class="mt-8 rounded-2xl border border-line bg-surface p-5 sm:p-6">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-fg">Unread notifications</h2>
                <RouterLink to="/notifications/all" class="text-sm font-semibold text-primary-strong hover:text-primary">View all</RouterLink>
            </div>
            <ul v-if="recent.length" class="mt-4 divide-y divide-line">
                <li v-for="item in recent" :key="item.id" class="py-3">
                    <p class="text-sm font-semibold text-fg">{{ item.subject }}</p>
                    <p class="mt-0.5 line-clamp-2 text-sm text-fg-muted">{{ item.message }}</p>
                    <p class="mt-1 text-xs text-fg-subtle">{{ formatDate(item.created_at) }}</p>
                </li>
            </ul>
            <div v-else class="mt-4 flex items-center gap-3 rounded-xl bg-muted px-4 py-5 text-sm text-fg-muted">
                <CheckCheck :size="18" class="text-primary" /> You're all caught up.
            </div>
        </div>
    </section>
</template>
