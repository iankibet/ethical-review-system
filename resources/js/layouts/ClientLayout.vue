<script setup>
import { Bell, Files, Menu, UserRound, X } from '@lucide/vue';
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import BrandMark from '../components/BrandMark.vue';
import ColorModeToggle from '../components/ColorModeToggle.vue';
import NotificationsMenu from '../components/NotificationsMenu.vue';
import UserMenu from '../components/UserMenu.vue';

const route = useRoute();
const mobileOpen = ref(false);

const links = [
    { label: 'Applications', path: '/applications', icon: Files },
    { label: 'Notifications', path: '/notifications/all', icon: Bell },
    { label: 'Profile', path: '/profile', icon: UserRound },
];
const isActive = (path) => route.path === path || route.path.startsWith(path + '/');

watch(() => route.fullPath, () => { mobileOpen.value = false; });
</script>

<template>
    <div class="min-h-screen bg-canvas">
        <header class="sticky top-0 z-30 border-b border-line bg-surface/85 backdrop-blur-xl">
            <div class="mx-auto flex h-18 max-w-6xl items-center gap-3 px-5 sm:px-8">
                <BrandMark to="/applications" class="mr-4" />

                <nav class="hidden flex-1 items-center gap-1 md:flex" aria-label="Primary navigation">
                    <RouterLink
                        v-for="link in links"
                        :key="link.path"
                        :to="link.path"
                        class="rounded-xl px-3.5 py-2 text-sm font-semibold transition"
                        :class="isActive(link.path) ? 'bg-primary-soft text-primary-strong' : 'text-fg-muted hover:bg-muted hover:text-fg'"
                        :aria-current="isActive(link.path) ? 'page' : undefined"
                    >
                        {{ link.label }}
                    </RouterLink>
                </nav>
                <div class="flex-1 md:hidden" />

                <ColorModeToggle />
                <NotificationsMenu />
                <UserMenu />
                <button type="button" class="rounded-xl p-2.5 text-fg-muted hover:bg-muted md:hidden" :aria-label="mobileOpen ? 'Close menu' : 'Open menu'" :aria-expanded="mobileOpen" @click="mobileOpen = !mobileOpen">
                    <X v-if="mobileOpen" :size="20" />
                    <Menu v-else :size="20" />
                </button>
            </div>

            <nav v-if="mobileOpen" class="border-t border-line px-5 py-3 md:hidden" aria-label="Primary navigation">
                <RouterLink
                    v-for="link in links"
                    :key="link.path"
                    :to="link.path"
                    class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold"
                    :class="isActive(link.path) ? 'bg-primary-soft text-primary-strong' : 'text-fg-muted hover:bg-muted'"
                >
                    <component :is="link.icon" :size="18" /> {{ link.label }}
                </RouterLink>
            </nav>
        </header>

        <main class="mx-auto max-w-6xl px-5 py-8 sm:px-8 sm:py-10">
            <slot />
        </main>
    </div>
</template>
