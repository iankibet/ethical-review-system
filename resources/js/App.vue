<script setup>
import { ShPopups } from '@iankibetsh/sh-tailwind';
import { useUserStore } from '@iankibetsh/sh-core';
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AdminLayout from './layouts/AdminLayout.vue';
import ClientLayout from './layouts/ClientLayout.vue';
import GuestLayout from './layouts/GuestLayout.vue';
import { isAdminUser } from './lib/app';

// One place decides the layout from the route and the signed-in user's role,
// so pages never import a layout themselves.
const route = useRoute();
const userStore = useUserStore();

const pageKey = computed(() => {
    // the outermost record that renders something (group and folder records don't)
    const top = route.matched.find((record) => record.components);
    if (!top) return route.path;
    const own = [...top.path.matchAll(/:(\w+)/g)].map(([, name]) => route.params[name]);
    return `${top.path}|${own.join('|')}`;
});

const layout = computed(() => {
    if (route.meta.guest) return GuestLayout;
    if (!route.meta.auth || !userStore.user) return null; // router guard is still resolving the user
    return isAdminUser(userStore.user) ? AdminLayout : ClientLayout;
});
</script>

<template>
    <component :is="layout" v-if="layout">
        <!-- remount when the top-level page or its own params change (/departments/1 → /2),
             but not when a nested child route changes (settings tabs / drill-downs) -->
        <RouterView :key="pageKey" />
    </component>
    <div v-else class="grid min-h-screen place-items-center bg-canvas">
        <span class="size-8 animate-spin rounded-full border-2 border-line border-t-primary" aria-label="Loading" />
    </div>
    <ShPopups />
</template>
