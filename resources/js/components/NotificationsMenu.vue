<script setup>
import { formatDate, shRepo } from '@iankibetsh/sh-core';
import { Bell, CheckCheck } from '@lucide/vue';
import { computed, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { useDropdown } from '../composables/useDropdown';
import { useNotificationStore } from '../stores/notifications';

const router = useRouter();
const store = useNotificationStore();
const { open, root, toggle } = useDropdown();
const notifications = computed(() => store.unread);
const unreadCount = computed(() => store.unreadCount);

onMounted(() => store.fetch().catch(() => {}));

const onToggle = () => {
    toggle();
    if (open.value) store.fetch().catch(() => {});
};

const openNotification = async (notification) => {
    open.value = false;
    try {
        const actionUrl = await store.markRead(notification.id);
        if (!actionUrl) return;
        if (/^https?:\/\//i.test(actionUrl)) {
            window.location.href = actionUrl;
        } else {
            await router.push(actionUrl);
        }
    } catch (reason) {
        shRepo.showToast(reason.response?.data?.message ?? 'Unable to open notification', 'error');
    }
};

const markAllRead = async () => {
    try {
        await store.markAllRead();
    } catch (reason) {
        shRepo.showToast(reason.response?.data?.message ?? 'Unable to update notifications', 'error');
    }
};
</script>

<template>
    <div ref="root" class="relative">
        <button
            type="button"
            class="relative rounded-xl p-2.5 text-fg-muted transition hover:bg-muted hover:text-fg"
            :aria-label="unreadCount ? `Notifications, ${unreadCount} unread` : 'Notifications'"
            :aria-expanded="open"
            @click.stop="onToggle"
        >
            <Bell :size="20" />
            <span
                v-if="unreadCount"
                class="absolute -right-0.5 -top-0.5 grid h-[1.1rem] min-w-[1.1rem] place-items-center rounded-full bg-primary px-1 text-[0.6rem] font-bold text-on-primary ring-2 ring-surface"
            >
                {{ unreadCount > 9 ? '9+' : unreadCount }}
            </span>
        </button>

        <Transition enter-active-class="transition duration-150" enter-from-class="translate-y-1 opacity-0" leave-active-class="transition duration-100" leave-to-class="translate-y-1 opacity-0">
            <div v-if="open" class="absolute right-0 z-40 mt-3 w-80 max-w-[calc(100vw-2.5rem)] rounded-2xl border border-line bg-surface p-4 shadow-2xl shadow-black/10">
                <div class="flex items-center justify-between">
                    <p class="font-semibold text-fg">Notifications</p>
                    <button v-if="unreadCount" type="button" class="text-xs font-semibold text-primary-strong transition hover:text-primary" @click.stop="markAllRead">
                        Mark all read
                    </button>
                </div>

                <div v-if="notifications.length" class="mt-3 max-h-96 space-y-1.5 overflow-y-auto">
                    <button
                        v-for="notification in notifications"
                        :key="notification.id"
                        type="button"
                        class="block w-full rounded-xl bg-primary-soft/60 px-3 py-2.5 text-left transition hover:bg-primary-soft"
                        @click="openNotification(notification)"
                    >
                        <div class="flex items-start gap-2">
                            <span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-primary" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-semibold text-fg">{{ notification.subject }}</p>
                                <p class="mt-0.5 line-clamp-2 text-xs leading-5 text-fg-muted">{{ notification.message }}</p>
                                <p class="mt-1 text-[0.68rem] text-fg-subtle">{{ formatDate(notification.created_at) }}</p>
                            </div>
                        </div>
                    </button>
                </div>
                <div v-else class="mt-4 flex flex-col items-center gap-2 rounded-xl bg-muted px-4 py-7 text-center">
                    <span class="grid size-10 place-items-center rounded-full bg-primary-soft text-primary-strong"><CheckCheck :size="20" /></span>
                    <p class="text-sm font-semibold text-fg">You're all caught up</p>
                    <p class="text-xs text-fg-muted">No unread notifications.</p>
                </div>

                <RouterLink to="/notifications/all" class="mt-3 block rounded-xl py-2 text-center text-sm font-semibold text-primary-strong transition hover:bg-muted">
                    View all notifications
                </RouterLink>
            </div>
        </Transition>
    </div>
</template>
