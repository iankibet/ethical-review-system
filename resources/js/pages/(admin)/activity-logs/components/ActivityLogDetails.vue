<script setup>
import { shApis } from '@iankibetsh/sh-core';
import { Bot, Check, Clock, Copy, Database, Globe, MapPin, Monitor, Network, RotateCw, Smartphone } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import CountryFlag from '@/components/CountryFlag.vue';
import { countryName, formatFull, timeAgo } from '@/lib/activity';
import DeviceIcon from './DeviceIcon.vue';

// Opened as a URL popup: /activity-logs?popup=drawer&comp=ActivityLogDetails&id=42
const props = defineProps({
    id: { type: Number, required: true },
});

const log = ref(null);
const loading = ref(true);
const failed = ref(false);
const copied = ref(false);

const load = async () => {
    loading.value = true;
    failed.value = false;
    try {
        const { data } = await shApis.doPost('admin/activity-logs:show', { params: [props.id] });
        log.value = data.log;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
};
onMounted(load);

const initials = computed(() => log.value?.user?.name.split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase());
const isMobile = computed(() => /android|ios|iphone|ipad|mobile/i.test(log.value?.os ?? ''));
const location = computed(() => {
    if (log.value?.country_code) return countryName(log.value.country_code);
    if (log.value?.ip_address && !log.value.is_public_ip) return 'Private network';
    return 'Unknown location';
});

const copyIp = async () => {
    try {
        await navigator.clipboard.writeText(log.value.ip_address);
        copied.value = true;
        setTimeout(() => { copied.value = false; }, 1500);
    } catch {
        // clipboard blocked (http / permissions) — the IP is still selectable
    }
};
</script>

<template>
    <!-- loading skeleton -->
    <div v-if="loading" class="animate-pulse space-y-5">
        <div class="h-6 w-28 rounded-full bg-muted" />
        <div class="h-7 w-4/5 rounded-lg bg-muted" />
        <div class="h-4 w-1/2 rounded bg-muted" />
        <div v-for="n in 3" :key="n" class="h-24 rounded-2xl bg-muted" />
    </div>

    <div v-else-if="failed" class="grid place-items-center gap-4 py-16 text-center">
        <p class="text-sm text-fg-muted">We couldn't load this activity.</p>
        <button type="button" class="inline-flex items-center gap-2 rounded-xl border border-line-strong px-4 py-2 text-sm font-semibold text-fg-muted hover:border-fg-subtle" @click="load">
            <RotateCw :size="16" /> Try again
        </button>
    </div>

    <article v-else class="space-y-6">
        <!-- what & when -->
        <!-- the drawer title already names the event; this is what happened -->
        <header>
            <h2 class="text-xl font-semibold leading-snug text-fg">{{ log.log }}</h2>
            <p class="mt-2 flex items-start gap-2 text-sm text-fg-muted">
                <Clock :size="16" class="mt-0.5 shrink-0 text-fg-subtle" />
                <span>{{ formatFull(log.created_at) }} <span class="whitespace-nowrap text-fg-subtle">· {{ timeAgo(log.created_at) }}</span></span>
            </p>
        </header>

        <!-- who -->
        <section class="rounded-2xl border border-line p-4">
            <h3 class="text-xs font-semibold uppercase tracking-wider text-fg-subtle">Performed by</h3>
            <div v-if="log.user" class="mt-3 flex items-center gap-3">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-primary-soft text-sm font-bold text-primary-strong">{{ initials }}</span>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-semibold text-fg">{{ log.user.name }}</p>
                    <p class="truncate text-sm text-fg-muted">{{ log.user.email }}</p>
                </div>
                <span v-if="log.user.role" class="rounded-full bg-muted px-2.5 py-1 text-xs font-medium capitalize text-fg-muted">{{ log.user.role.replaceAll('_', ' ') }}</span>
            </div>
            <div v-else class="mt-3 flex items-center gap-3 text-fg-muted">
                <span class="grid size-11 place-items-center rounded-xl bg-muted"><Bot :size="20" /></span>
                <p class="text-sm">System or signed-out visitor</p>
            </div>
        </section>

        <!-- where -->
        <section class="rounded-2xl border border-line p-4">
            <h3 class="text-xs font-semibold uppercase tracking-wider text-fg-subtle">Location</h3>
            <div class="mt-3 flex items-center gap-4">
                <CountryFlag v-if="log.country_code" :code="log.country_code" size="lg" />
                <span v-else class="grid h-9 w-12 place-items-center rounded-md bg-muted text-fg-subtle">
                    <Network v-if="log.ip_address && !log.is_public_ip" :size="18" />
                    <Globe v-else :size="18" />
                </span>
                <div class="min-w-0">
                    <p class="font-semibold text-fg">{{ location }}</p>
                    <p v-if="log.country_code" class="text-sm text-fg-muted">Country code {{ log.country_code }}</p>
                    <p v-else-if="log.is_public_ip" class="text-sm text-fg-muted">Country not detected for this IP</p>
                </div>
            </div>
            <div v-if="log.ip_address" class="mt-4 flex items-center justify-between gap-3 rounded-xl bg-muted px-3 py-2.5">
                <span class="flex min-w-0 items-center gap-2">
                    <MapPin :size="16" class="shrink-0 text-fg-subtle" />
                    <code class="truncate font-mono text-sm text-fg">{{ log.ip_address }}</code>
                </span>
                <button type="button" class="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-semibold text-fg-muted hover:bg-surface hover:text-fg" :aria-label="copied ? 'Copied' : 'Copy IP address'" @click="copyIp">
                    <Check v-if="copied" :size="14" class="text-primary-strong" />
                    <Copy v-else :size="14" />
                    {{ copied ? 'Copied' : 'Copy' }}
                </button>
            </div>
        </section>

        <!-- device -->
        <section v-if="log.device" class="rounded-2xl border border-line p-4">
            <h3 class="text-xs font-semibold uppercase tracking-wider text-fg-subtle">Device</h3>
            <div class="mt-3 grid grid-cols-2 gap-3">
                <div class="rounded-xl bg-muted p-3">
                    <DeviceIcon kind="os" :name="log.os">
                        <component :is="isMobile ? Smartphone : Monitor" :size="20" class="text-fg-subtle" />
                    </DeviceIcon>
                    <p class="mt-2 text-xs text-fg-muted">Operating system</p>
                    <p class="truncate text-sm font-semibold text-fg">{{ log.os ?? 'Unknown' }}</p>
                </div>
                <div class="rounded-xl bg-muted p-3">
                    <DeviceIcon kind="browser" :name="log.browser">
                        <Globe :size="20" class="text-fg-subtle" />
                    </DeviceIcon>
                    <p class="mt-2 text-xs text-fg-muted">Browser</p>
                    <p class="truncate text-sm font-semibold text-fg">{{ log.browser ?? 'Unknown' }}</p>
                </div>
            </div>
        </section>

        <!-- affected record -->
        <section v-if="log.model" class="rounded-2xl border border-line p-4">
            <h3 class="text-xs font-semibold uppercase tracking-wider text-fg-subtle">Affected record</h3>
            <div class="mt-3 flex items-center gap-3">
                <span class="grid size-11 place-items-center rounded-xl bg-muted text-fg-muted"><Database :size="19" /></span>
                <div class="min-w-0">
                    <p class="font-semibold text-fg">{{ log.model }} <span v-if="log.model_id" class="font-normal text-fg-subtle">#{{ log.model_id }}</span></p>
                    <p class="truncate font-mono text-xs text-fg-subtle">{{ log.model_class }}</p>
                </div>
            </div>
        </section>

        <footer class="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-4 text-xs text-fg-subtle">
            <span>Log #{{ log.id }}</span>
            <code class="font-mono">{{ log.created_at }}</code>
        </footer>
    </article>
</template>
