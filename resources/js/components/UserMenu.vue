<script setup>
import { getAuthStrategy, useStreamline, useUserStore } from '@iankibetsh/sh-core';
import { clearTableCache } from '@iankibetsh/sh-tailwind';
import { ChevronDown, LogOut, UserRound } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useDropdown } from '../composables/useDropdown';
import { initialsOf } from '../lib/app';
import { rememberEmail } from '../lib/rememberedAccount';
import ColorModeToggle from './ColorModeToggle.vue';

const router = useRouter();
const userStore = useUserStore();
const { service: authStream } = useStreamline('auth/user');
const { open, root, toggle } = useDropdown();
const signingOut = ref(false);

const user = computed(() => userStore.user);
const roleLabel = computed(() => user.value?.role === 'client' && userStore.isAllowedTo('ethics.review')
    ? 'Independent reviewer'
    : user.value?.role?.replaceAll('_', ' ') || 'User');

const logout = async () => {
    signingOut.value = true;
    rememberEmail(user.value?.email);
    try {
        await authStream.logout();
    } finally {
        getAuthStrategy().clear();
        userStore.$reset();
        await clearTableCache();
        signingOut.value = false;
        await router.replace('/login');
    }
};
</script>

<template>
    <div ref="root" class="relative">
        <button
            type="button"
            class="flex items-center gap-2 rounded-xl p-1.5 pr-2 text-left transition hover:bg-muted"
            :aria-expanded="open"
            aria-label="Open user menu"
            @click.stop="toggle"
        >
            <span class="grid size-9 place-items-center rounded-lg bg-primary-soft text-xs font-bold text-primary-strong">{{ initialsOf(user?.name) }}</span>
            <span class="hidden sm:block">
                <span class="block max-w-40 truncate text-sm font-semibold leading-4 text-fg">{{ user?.name || 'Loading...' }}</span>
                <span class="block max-w-40 truncate text-xs capitalize text-fg-subtle">{{ roleLabel }}</span>
            </span>
            <ChevronDown :size="16" class="hidden text-fg-subtle sm:block" />
        </button>

        <Transition enter-active-class="transition duration-150" enter-from-class="translate-y-1 opacity-0" leave-active-class="transition duration-100" leave-to-class="translate-y-1 opacity-0">
            <div v-if="open" class="absolute right-0 z-40 mt-3 w-72 rounded-2xl border border-line bg-surface p-2 shadow-2xl shadow-black/10">
                <div class="border-b border-line px-3 py-3">
                    <p class="truncate text-sm font-semibold text-fg">{{ user?.name }}</p>
                    <p class="mt-0.5 truncate text-xs text-fg-subtle">{{ user?.email }}</p>
                </div>
                <div class="border-b border-line px-1 py-3">
                    <p class="mb-2 px-2 text-[0.68rem] font-bold uppercase tracking-[0.18em] text-fg-subtle">Appearance</p>
                    <ColorModeToggle variant="full" />
                </div>
                <RouterLink to="/profile" class="mt-1 flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-fg-muted transition hover:bg-muted hover:text-fg">
                    <UserRound :size="17" />
                    Your profile
                </RouterLink>
                <button
                    type="button"
                    class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold text-red-600 transition hover:bg-red-500/10 disabled:opacity-60 dark:text-red-400"
                    :disabled="signingOut"
                    @click="logout"
                >
                    <LogOut :size="17" />
                    {{ signingOut ? 'Signing out...' : 'Sign out' }}
                </button>
            </div>
        </Transition>
    </div>
</template>
