<script setup>
import { ShForm, ShTable } from '@iankibetsh/sh-tailwind';
import { Building2, ChevronRight, Plus, X } from '@lucide/vue';
import { ref } from 'vue';

const createOpen = ref(false);
const tableReload = ref(0);

const columns = [
    { name: 'name', label: 'Department' },
    { name: 'description', label: 'Description' },
    { name: 'users_count', label: 'Users', format: 'number' },
    { name: 'permissions_count', label: 'Modules', format: 'number' },
    { name: 'created_at', label: 'Created', format: 'date' },
];

const fields = [
    { name: 'name', label: 'Department name', placeholder: 'e.g. Editorial', required: true },
    {
        name: 'description',
        type: 'textarea',
        label: 'Description',
        placeholder: 'What does this department manage?',
        rows: 4,
    },
];

const departmentCreated = () => {
    createOpen.value = false;
    tableReload.value++;
};
</script>

<template>
    <div>
        <section>
            <div class="mb-8 flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="max-w-2xl leading-7 text-fg-muted">
                        Group administrators by responsibility and control the permissions available to each team.
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-primary px-4 py-3 text-sm font-semibold text-on-primary shadow-sm transition hover:bg-primary-hover"
                    @click="createOpen = true"
                >
                    <Plus :size="18" />
                    Add department
                </button>
            </div>

            <div class="rounded-[1.5rem] border border-line bg-surface p-4 shadow-[0_24px_70px_-45px_rgba(15,35,30,0.45)] sm:p-6">
                <ShTable
                    endpoint="admin/departments:list"
                    :columns="columns"
                    :reload="tableReload"
                    row-link="/departments/{id}"
                    search-placeholder="Search departments"
                    sort-by="created_at"
                    sort-method="desc"
                    empty-message="No departments have been added yet."
                    :cache="false"
                >
                    <!-- a real link (keyboard, middle-click, new tab) that looks clickable -->
                    <template #cell-name="{ row }">
                        <RouterLink :to="`/departments/${row.id}`" class="group/name flex items-center gap-3" @click.stop>
                            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-primary-soft text-primary-strong"><Building2 :size="17" /></span>
                            <span class="font-semibold text-fg group-hover/name:text-primary-strong group-hover/name:underline">{{ row.name }}</span>
                        </RouterLink>
                    </template>
                    <template #actions="{ row }">
                        <RouterLink :to="`/departments/${row.id}`" class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-sm font-semibold text-primary-strong transition hover:bg-primary-soft" :aria-label="`Manage ${row.name} permissions`" @click.stop>
                            Permissions <ChevronRight :size="16" />
                        </RouterLink>
                    </template>
                </ShTable>
            </div>
        </section>

        <Transition enter-active-class="transition duration-200" enter-from-class="opacity-0" leave-active-class="transition duration-150" leave-to-class="opacity-0">
            <div v-if="createOpen" class="fixed inset-0 z-[70] grid place-items-center bg-black/50 p-5 backdrop-blur-sm" @click.self="createOpen = false">
                <div class="w-full max-w-lg rounded-3xl border border-line bg-surface p-6 shadow-2xl sm:p-8">
                    <div class="flex items-start justify-between gap-4">
                        <div class="flex gap-4">
                            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-muted text-fg">
                                <Building2 :size="21" />
                            </span>
                            <div>
                                <h2 class="text-xl font-semibold text-fg">New department</h2>
                                <p class="mt-1 text-sm leading-6 text-fg-muted">Create the department first, then select its permissions.</p>
                            </div>
                        </div>
                        <button type="button" class="rounded-lg p-2 text-fg-subtle hover:bg-muted hover:text-fg" aria-label="Close" @click="createOpen = false">
                            <X :size="19" />
                        </button>
                    </div>

                    <div class="mt-7">
                        <ShForm
                            action="admin/departments:create"
                            :fields="fields"
                            submit-label="Create department"
                            success-message="Department created"
                            @success="departmentCreated"
                        />
                    </div>
                </div>
            </div>
        </Transition>
    </div>
</template>
