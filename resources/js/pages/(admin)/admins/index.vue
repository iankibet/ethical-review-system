<script setup>
definePage({meta:{
    title: 'Administrators',
    description: 'Review administrator accounts, departments, and contact details.'
}})
import { useUserStore } from '@iankibetsh/sh-core';
import { ShTable } from '@iankibetsh/sh-tailwind';
import { ChevronRight, UserRoundPlus } from '@lucide/vue';
import { initialsOf } from '@/lib/app';

const columns = [
    { name: 'name', label: 'Name', sortable: false },
    { name: 'email', label: 'Email address', sortable: false },
    { name: 'phone', label: 'Phone', sortable: false },
    { name: 'department', label: 'Department', sortable: false },
    { name: 'role', label: 'Role', sortable: false },
    { name: 'created_at', label: 'Joined', format: 'date', sortable: false },
];

const user = useUserStore();
</script>

<template>
    <div>
        <section>
            <div v-if="user.isAllowedTo('admins.create')" class="mb-5 flex justify-end">
                <RouterLink to="/admins/create" class="inline-flex items-center gap-2 rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary hover:bg-primary-hover">
                    <UserRoundPlus :size="17" /> Add admin
                </RouterLink>
            </div>

            <div class="rounded-[1.5rem] border border-line bg-surface p-4 shadow-[0_24px_70px_-45px_rgba(15,35,30,0.45)] sm:p-6">
                <ShTable
                    endpoint="admin/admins:list"
                    :columns="columns"
                    row-link="/admins/{id}"
                    search-placeholder="Search administrators"
                    sort-by="users.created_at"
                    sort-method="desc"
                    empty-message="No administrators found."
                    :cache="false"
                >
                    <!-- a real link (keyboard, middle-click, new tab) that looks clickable -->
                    <template #cell-name="{ row }">
                        <RouterLink :to="`/admins/${row.id}`" class="group/name flex items-center gap-3" @click.stop>
                            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-primary-soft text-xs font-bold text-primary-strong">{{ initialsOf(row.name) }}</span>
                            <span class="font-semibold text-fg group-hover/name:text-primary-strong group-hover/name:underline">{{ row.name }}</span>
                        </RouterLink>
                    </template>
                    <template #actions="{ row }">
                        <RouterLink :to="`/admins/${row.id}`" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-sm font-semibold text-primary-strong transition hover:bg-primary-soft" :aria-label="`View ${row.name}`" @click.stop>
                            View <ChevronRight :size="16" />
                        </RouterLink>
                    </template>
                </ShTable>
            </div>
        </section>
    </div>
</template>
