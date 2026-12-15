<script setup>
import { ChevronRight, Menu, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AppSidebar from '../components/AppSidebar.vue';
import ColorModeToggle from '../components/ColorModeToggle.vue';
import NotificationsMenu from '../components/NotificationsMenu.vue';
import UserMenu from '../components/UserMenu.vue';
import { appName } from '../lib/app';
import { breadcrumbLabel } from '../lib/pageMeta';

const route = useRoute();
const mobileOpen = ref(false);

const COLLAPSE_KEY = 'admin_sidebar_collapsed';
const readCollapsed = () => {
    try { return localStorage.getItem(COLLAPSE_KEY) === '1'; } catch { return false; }
};
const collapsed = ref(readCollapsed());
const toggleCollapse = () => {
    collapsed.value = !collapsed.value;
    try { localStorage.setItem(COLLAPSE_KEY, collapsed.value ? '1' : '0'); } catch { /* ignore */ }
};

const pageTitle = computed(() => route.meta.title || 'Dashboard');
const breadcrumbs = computed(() => {
    const trail = [...(route.meta.breadcrumbs ?? [])];
    // a page may list itself last; the current-page crumb below stands in for it
    if (trail.at(-1)?.to === route.path) trail.pop();
    return [...trail, { label: breadcrumbLabel.value || pageTitle.value }];
});

watch(() => route.fullPath, () => { mobileOpen.value = false; });
</script>

<template>
    <div class="min-h-screen bg-canvas transition-[padding] duration-300" :class="collapsed ? 'lg:pl-20' : 'lg:pl-72'">
        <!-- desktop sidebar -->
        <aside
            class="fixed inset-y-0 left-0 z-40 hidden border-r border-line bg-surface transition-[width] duration-300 lg:block"
            :class="collapsed ? 'w-20' : 'w-72'"
            aria-label="Main navigation"
        >
            <AppSidebar :collapsed="collapsed" @toggle-collapse="toggleCollapse" />
        </aside>

        <!-- mobile drawer -->
        <Transition enter-active-class="transition-opacity duration-200" enter-from-class="opacity-0" leave-active-class="transition-opacity duration-200" leave-to-class="opacity-0">
            <button v-if="mobileOpen" type="button" class="fixed inset-0 z-40 bg-black/50 backdrop-blur-sm lg:hidden" aria-label="Close navigation" @click="mobileOpen = false" />
        </Transition>
        <aside
            class="fixed inset-y-0 left-0 z-50 w-72 border-r border-line bg-surface shadow-2xl transition-transform duration-300 lg:hidden"
            :class="mobileOpen ? 'translate-x-0' : '-translate-x-full'"
            aria-label="Main navigation"
        >
            <button type="button" class="absolute right-3 top-5 rounded-lg p-2 text-fg-subtle hover:bg-muted hover:text-fg" aria-label="Close navigation" @click="mobileOpen = false">
                <X :size="20" />
            </button>
            <AppSidebar mobile @navigate="mobileOpen = false" />
        </aside>

        <header class="sticky top-0 z-30 border-b border-line bg-surface/85 backdrop-blur-xl">
            <div class="flex h-18 items-center gap-3 px-5 sm:px-8">
                <button type="button" class="rounded-xl border border-line bg-surface p-2.5 text-fg-muted shadow-sm transition hover:text-fg lg:hidden" aria-label="Open navigation" @click="mobileOpen = true">
                    <Menu :size="20" />
                </button>

                <div class="min-w-0 flex-1">
                    <!-- phones show only the current page; the trail appears from sm up -->
                    <nav class="flex min-w-0 items-center gap-1.5 overflow-hidden text-sm" aria-label="Breadcrumb">
                        <template v-for="(crumb, index) in breadcrumbs" :key="`${crumb.label}-${index}`">
                            <ChevronRight v-if="index" :size="14" class="hidden shrink-0 text-fg-subtle sm:block" />
                            <RouterLink v-if="crumb.to && index < breadcrumbs.length - 1" :to="crumb.to" class="hidden shrink-0 font-medium text-fg-subtle transition hover:text-fg sm:inline">{{ crumb.label }}</RouterLink>
                            <span v-else-if="index < breadcrumbs.length - 1" class="hidden shrink-0 font-medium text-fg-subtle sm:inline">{{ crumb.label }}</span>
                            <span v-else class="truncate font-semibold text-fg" aria-current="page">{{ crumb.label }}</span>
                        </template>
                    </nav>
                    <p class="hidden truncate text-xs text-fg-subtle sm:block">{{ route.meta.description || `${appName} administration` }}</p>
                </div>

                <ColorModeToggle />
                <NotificationsMenu />
                <UserMenu />
            </div>
        </header>

        <main class="px-5 py-8 sm:px-8 sm:py-10">
            <div class="mx-auto max-w-7xl">
                <slot />
            </div>
        </main>
    </div>
</template>
