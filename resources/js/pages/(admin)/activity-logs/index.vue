<script setup>
import { ShTable, usePopups } from '@iankibetsh/sh-tailwind';
import { ChevronRight } from '@lucide/vue';
import CountryFlag from '@/components/CountryFlag.vue';
import { eventDot, eventLabel, eventText, formatDay, formatTime } from '@/lib/activity';

const columns = [
    { name: 'created_at', label: 'Time', sortable: false },
    { name: 'user', label: 'User', sortable: false },
    // event + what happened, in one column (see #cell-log)
    { name: 'log', label: 'Activity', sortable: false },
    { name: 'ip_address', label: 'IP address', sortable: false },
    { name: 'device', label: 'Device', sortable: false },
];

// Details live in a URL popup (ActivityLogDetails), so they can be shared and survive
// refresh. The drawer is titled with the event ("Department permissions updated"),
// so the row click and the Details link both open it through openDetails.
// Rows open on click without `row-link`, so they get the clickable row style here.
const rowClasses = { tr: 'cursor-pointer transition-colors hover:bg-primary-soft/50' };

const popups = usePopups();
const openDetails = (row) => popups.open('ActivityLogDetails', { type: 'drawer', title: eventLabel(row.slug), props: { id: row.id } });
</script>

<template>
    <div>
        <section>
            <div class="mb-8">
                <p class="max-w-2xl leading-7 text-fg-muted">
                    Review sign-ins and administrative changes across the workspace. Select an entry for the full details.
                </p>
            </div>

            <div class="rounded-[1.5rem] border border-line bg-surface p-4 shadow-[0_24px_70px_-45px_rgba(15,35,30,0.45)] sm:p-6">
                <ShTable
                    endpoint="admin/activity-logs:list"
                    :columns="columns"
                    :classes="rowClasses"
                    search-placeholder="Search activity, users, devices, or IP addresses"
                    sort-by="logs.created_at"
                    sort-method="desc"
                    empty-message="No activity has been recorded yet."
                    :cache="false"
                    @row-click="openDetails"
                >
                    <template #cell-created_at="{ value }">
                        <span class="block whitespace-nowrap font-medium text-fg">{{ formatDay(value) }}</span>
                        <span class="block whitespace-nowrap text-xs text-fg-muted">{{ formatTime(value) }}</span>
                    </template>
                    <template #cell-log="{ row, value }">
                        <span class="flex items-center gap-1.5 text-xs font-semibold" :class="eventText(row.slug)">
                            <span class="size-1.5 shrink-0 rounded-full" :class="eventDot(row.slug)" />
                            {{ eventLabel(row.slug) }}
                        </span>
                        <span class="mt-0.5 block text-sm text-fg">{{ value }}</span>
                    </template>
                    <template #actions="{ row }">
                        <button type="button" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-sm font-semibold text-primary-strong transition hover:bg-primary-soft" :aria-label="`Details for ${eventLabel(row.slug)}`" @click.stop="openDetails(row)">
                            Details <ChevronRight :size="16" />
                        </button>
                    </template>
                    <template #cell-ip_address="{ row, value }">
                        <span v-if="!value || value === 'UNKNOWN'" class="text-fg-subtle">—</span>
                        <span v-else class="inline-flex items-center gap-2 whitespace-nowrap">
                            <CountryFlag :code="row.country_code" />
                            <code class="font-mono text-xs text-fg-muted">{{ value }}</code>
                        </span>
                    </template>
                </ShTable>
            </div>
        </section>
    </div>
</template>
