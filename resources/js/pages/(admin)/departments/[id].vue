<script setup>
import { shApis, shRepo, useStreamline, useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm } from '@iankibetsh/sh-tailwind';
import {
    ArrowLeft, ChevronDown, ChevronsDownUp, ChevronsUpDown, Copy, LoaderCircle, Pencil, Search, X,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import DepartmentPicker from './components/DepartmentPicker.vue';
import PermissionModuleRow from './components/PermissionModuleRow.vue';
import { flatten, moduleState, nodeMatches, matches, sameSelection } from './permissions';
import { useBreadcrumbLabel } from '@/lib/pageMeta';

definePage({ meta: { title: 'Department permissions' } });

const route = useRoute();
const router = useRouter();
const { getActionUrl, props, service } = useStreamline('admin/departments', Number(route.params.id));
const department = computed(() => props.department);
const userStore = useUserStore();
const modules = computed(() => props.modules ?? []);

// --- selection state: { [module]: string[] } -----------------------------------
const selected = ref({});
const saved = ref({});
const saving = ref(false);
const expanded = ref(new Set()); // module slugs opened by the user

// plain deep copy: structuredClone() throws on Vue's reactive proxies
const clone = (value) => JSON.parse(JSON.stringify(value));
const catalogOf = (module) => new Set(module.permissions);
const selectionFrom = (permissions) => {
    const byModule = Object.fromEntries(modules.value.map((module) => [module.module, []]));
    (permissions ?? []).forEach((entry) => {
        const module = modules.value.find((item) => item.module === entry.module);
        // ignore slugs that are no longer in the catalog
        if (module) byModule[entry.module] = entry.permissions.filter((slug) => catalogOf(module).has(slug));
    });
    return byModule;
};

watch(
    () => [props.department, props.modules],
    ([loaded, loadedModules]) => {
        if (!loaded || !loadedModules?.length) return;
        selected.value = selectionFrom(loaded.permissions);
        saved.value = clone(selectionFrom(loaded.permissions));
        // a small catalog reads best fully open; a big one starts as an overview
        if (modules.value.length <= 6) expanded.value = new Set(modules.value.map((module) => module.module));
    },
    { immediate: true },
);

const dirtyModules = computed(() => modules.value.filter((module) => !sameSelection(selected.value[module.module], saved.value[module.module])));
const isDirty = computed(() => dirtyModules.value.length > 0);
const setModule = (module, permissions) => { selected.value[module.module] = permissions; };
const discard = () => { selected.value = clone(saved.value); };

const save = async () => {
    saving.value = true;
    try {
        const response = await service.syncPermissions(department.value.id, {
            modules: modules.value.map((module) => ({ module: module.module, permissions: selected.value[module.module] ?? [] })),
        });
        const count = dirtyModules.value.length;
        props.department = { ...props.department, ...response.department };
        saved.value = clone(selectionFrom(response.department.permissions));
        selected.value = clone(saved.value);
        shRepo.showToast(`Permissions saved (${count} ${count === 1 ? 'module' : 'modules'})`);
        // refresh the signed-in user's permissions quietly (no spinner, no reload)
        // so the menu and v-if-user-can reflect the change straight away
        userStore.fetchUser('auth/user:current').catch(() => {});
    } catch (reason) {
        shRepo.showToast(reason.response?.data?.message ?? 'Unable to save permissions', 'error');
    } finally {
        saving.value = false;
    }
};

// --- totals -------------------------------------------------------------------
const totals = computed(() => {
    const all = modules.value.reduce((sum, module) => sum + module.permissions.length, 0);
    const granted = modules.value.reduce((sum, module) => sum + (selected.value[module.module]?.length ?? 0), 0);
    const withAccess = modules.value.filter((module) => selected.value[module.module]?.length).length;
    return { all, granted, withAccess };
});

// --- search, filters, expansion ----------------------------------------------
const search = ref('');
const query = computed(() => search.value.trim().toLowerCase());
const filter = ref('all');

const stateOf = (module) => moduleState(selected.value[module.module] ?? [], module);
const filters = computed(() => [
    { key: 'all', label: 'All', count: modules.value.length },
    { key: 'full', label: 'Full', count: modules.value.filter((module) => stateOf(module) === 'all').length },
    { key: 'partial', label: 'Partial', count: modules.value.filter((module) => stateOf(module) === 'partial').length },
    { key: 'none', label: 'No access', count: modules.value.filter((module) => stateOf(module) === 'none').length },
    { key: 'changed', label: 'Unsaved', count: dirtyModules.value.length },
]);

const moduleHitsQuery = (module) => !query.value
    || matches(module.label, query.value)
    || matches(module.module, query.value)
    || module.tree.some((node) => nodeMatches(node, query.value));
// a search that matches permissions inside a module opens it
const permissionHit = (module) => query.value && flatten(module.tree).some((node) => matches(node.label, query.value) || matches(node.slug, query.value));

const visibleModules = computed(() => modules.value.filter((module) => {
    if (!moduleHitsQuery(module)) return false;
    switch (filter.value) {
        case 'full': return stateOf(module) === 'all';
        case 'partial': return stateOf(module) === 'partial';
        case 'none': return stateOf(module) === 'none';
        case 'changed': return dirtyModules.value.includes(module);
        default: return true;
    }
}));

const isExpanded = (module) => expanded.value.has(module.module) || Boolean(permissionHit(module));
const toggleExpand = (module) => {
    const next = new Set(expanded.value);
    next.has(module.module) ? next.delete(module.module) : next.add(module.module);
    expanded.value = next;
};
const allExpanded = computed(() => visibleModules.value.length > 0 && visibleModules.value.every((module) => expanded.value.has(module.module)));
const toggleAllExpanded = () => {
    expanded.value = allExpanded.value ? new Set() : new Set(visibleModules.value.map((module) => module.module));
};

const grantVisible = (grant) => {
    visibleModules.value.forEach((module) => { selected.value[module.module] = grant ? [...module.permissions] : []; });
};

// --- other departments: switch + copy -------------------------------------------
const departments = ref([]);
let departmentsLoaded = false;
const loadDepartments = async () => {
    if (departmentsLoaded) return;
    try {
        const { data } = await shApis.doPost('admin/departments:options');
        departments.value = data.departments ?? [];
        departmentsLoaded = true;
    } catch {
        departments.value = [];
    }
};

const switchTo = (target) => router.push(`/departments/${target.id}`);

const copyFrom = async (source) => {
    try {
        const { data } = await shApis.doPost('admin/departments:get', { params: [source.id] });
        selected.value = selectionFrom(data.department.permissions);
        filter.value = 'all';
        shRepo.showToast(`Copied from ${source.name}. Review, then save.`, 'info');
    } catch (reason) {
        shRepo.showToast(reason.response?.data?.message ?? 'Unable to copy permissions', 'error');
    }
};

// --- details + unsaved-change guards -------------------------------------------
const departmentFields = [
    { name: 'name', label: 'Department name', required: true },
    { name: 'description', type: 'textarea', label: 'Description', rows: 4 },
];
const departmentUpdated = (response) => { props.department = { ...props.department, ...response.department }; };

onBeforeRouteLeave(async () => {
    if (!isDirty.value) return true;
    const result = await shRepo.confirmAction('Discard unsaved changes?', `You changed ${dirtyModules.value.length} module(s) and haven't saved.`, {
        confirmButtonText: 'Discard changes',
        cancelButtonText: 'Keep editing',
        showLoaderOnConfirm: false,
    });
    return Boolean(result.isConfirmed);
});
const beforeUnload = (event) => {
    if (isDirty.value) event.preventDefault();
};
onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload));

useBreadcrumbLabel(() => department.value?.name);
</script>

<template>
    <div class="pb-24">
        <!-- first load only: `loading` also flips during service calls (save), which must not swap the page out -->
        <div v-if="!department" class="grid min-h-[30rem] place-items-center text-fg-muted">
            <LoaderCircle :size="24" class="animate-spin" />
        </div>

        <section v-else>
            <!-- header -->
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <RouterLink to="/departments" class="inline-flex items-center gap-1.5 text-xs font-medium text-fg-subtle transition hover:text-fg">
                        <ArrowLeft :size="14" /> Departments
                    </RouterLink>
                    <DepartmentPicker class="mt-1" :departments="departments" :current-id="department.id" @open="loadDepartments" @select="switchTo">
                        <template #trigger="{ open }">
                            <button type="button" class="group flex max-w-full items-center gap-1.5 text-left" :aria-expanded="open" aria-label="Switch department">
                                <h1 class="truncate text-xl font-semibold tracking-[-0.02em] text-fg">{{ department.name }}</h1>
                                <ChevronDown :size="16" class="shrink-0 text-fg-subtle transition group-hover:text-fg" />
                            </button>
                        </template>
                    </DepartmentPicker>
                    <p class="mt-0.5 text-sm text-fg-muted">
                        <span v-if="department.description">{{ department.description }} · </span>
                        {{ department.users_count ?? 0 }} {{ department.users_count === 1 ? 'member' : 'members' }}
                        · {{ totals.withAccess }}/{{ modules.length }} modules
                        · {{ totals.granted }}/{{ totals.all }} permissions
                    </p>
                </div>

                <div class="flex shrink-0 gap-1.5">
                    <DepartmentPicker :departments="departments" :current-id="department.id" align="right" empty-text="No other departments to copy from." @open="loadDepartments" @select="copyFrom">
                        <template #trigger>
                            <button type="button" class="inline-flex items-center gap-1.5 rounded-lg border border-line px-2.5 py-1.5 text-xs font-semibold text-fg-muted transition hover:border-line-strong hover:text-fg">
                                <Copy :size="14" /> Copy from…
                            </button>
                        </template>
                    </DepartmentPicker>
                    <ShDialogForm
                        title="Edit department"
                        :action="getActionUrl('updateDetails')"
                        :fields="departmentFields"
                        :current-data="department"
                        submit-label="Save changes"
                        success-message="Department details updated"
                        btn-class="inline-flex items-center gap-1.5 rounded-lg border border-line px-2.5 py-1.5 text-xs font-semibold text-fg-muted transition hover:border-line-strong hover:text-fg"
                        @success="departmentUpdated"
                    >
                        <template #trigger><Pencil :size="14" /> Edit</template>
                    </ShDialogForm>
                </div>
            </div>

            <!-- permissions -->
            <!-- no overflow-hidden here: it would break the sticky toolbar -->
            <div class="mt-5 rounded-xl border border-line bg-surface">
                <div class="flex flex-wrap items-center gap-2 rounded-t-xl border-b border-line bg-surface px-3 py-2 lg:sticky lg:top-18 lg:z-20">
                    <label class="relative min-w-48 flex-1 sm:max-w-64">
                        <Search :size="14" class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-fg-subtle" />
                        <input v-model="search" type="text" role="searchbox" placeholder="Search permissions" class="w-full rounded-lg border border-line bg-surface py-1.5 pl-8 pr-7 text-sm text-fg outline-none transition placeholder:text-fg-subtle focus:border-primary">
                        <button v-if="search" type="button" class="absolute right-1.5 top-1/2 -translate-y-1/2 rounded p-0.5 text-fg-subtle hover:text-fg" aria-label="Clear search" @click="search = ''"><X :size="14" /></button>
                    </label>

                    <div class="flex flex-wrap gap-0.5" role="tablist" aria-label="Filter modules">
                        <button
                            v-for="item in filters"
                            :key="item.key"
                            type="button"
                            role="tab"
                            :aria-selected="filter === item.key"
                            class="whitespace-nowrap rounded-md px-2 py-1 text-xs font-medium transition"
                            :class="filter === item.key ? 'bg-muted text-fg' : 'text-fg-subtle hover:text-fg'"
                            @click="filter = item.key"
                        >
                            {{ item.label }} <span class="tabular-nums opacity-60">{{ item.count }}</span>
                        </button>
                    </div>

                    <div class="ml-auto flex items-center gap-0.5 text-xs font-medium text-fg-subtle">
                        <button type="button" class="whitespace-nowrap rounded-md px-2 py-1 hover:bg-muted hover:text-fg" :title="search || filter !== 'all' ? 'Grant everything in the shown modules' : 'Grant everything'" @click="grantVisible(true)">Grant all</button>
                        <button type="button" class="whitespace-nowrap rounded-md px-2 py-1 hover:bg-muted hover:text-fg" :title="search || filter !== 'all' ? 'Revoke everything in the shown modules' : 'Revoke everything'" @click="grantVisible(false)">Revoke all</button>
                        <button type="button" class="rounded-md p-1 hover:bg-muted hover:text-fg" :title="allExpanded ? 'Collapse all' : 'Expand all'" :aria-label="allExpanded ? 'Collapse all' : 'Expand all'" @click="toggleAllExpanded">
                            <ChevronsDownUp v-if="allExpanded" :size="15" />
                            <ChevronsUpDown v-else :size="15" />
                        </button>
                    </div>
                </div>

                <div class="divide-y divide-line [&>*:last-child]:rounded-b-xl">
                    <PermissionModuleRow
                        v-for="module in visibleModules"
                        :key="module.module"
                        :module="module"
                        :selected="selected[module.module] ?? []"
                        :saved="saved[module.module] ?? []"
                        :expanded="isExpanded(module)"
                        :query="query"
                        @change="setModule(module, $event)"
                        @toggle-expand="toggleExpand(module)"
                    />
                    <p v-if="!visibleModules.length" class="px-4 py-10 text-center text-sm text-fg-muted">
                        No modules match. <button type="button" class="font-semibold text-primary-strong hover:text-primary" @click="search = ''; filter = 'all'">Clear filters</button>
                    </p>
                </div>
            </div>
        </section>

        <!-- unsaved changes -->
        <Transition enter-active-class="transition duration-200 ease-out" enter-from-class="translate-y-4 opacity-0" leave-active-class="transition duration-150 ease-in" leave-to-class="translate-y-4 opacity-0">
            <div v-if="isDirty" class="fixed inset-x-0 bottom-4 z-30 flex justify-center px-4">
                <div class="flex w-full max-w-xl items-center gap-3 rounded-xl border border-line bg-surface py-2 pl-4 pr-2 shadow-xl shadow-black/15">
                    <p class="min-w-0 flex-1 truncate text-sm text-fg-muted" :title="dirtyModules.map((module) => module.label).join(', ')">
                        <span class="font-semibold text-fg">{{ dirtyModules.length }} unsaved</span>
                        · {{ dirtyModules.map((module) => module.label).join(', ') }}
                    </p>
                    <button type="button" class="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-fg-muted hover:bg-muted hover:text-fg" :disabled="saving" @click="discard">Discard</button>
                    <button type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-on-primary transition hover:bg-primary-hover disabled:opacity-60" :disabled="saving" @click="save">
                        <LoaderCircle v-if="saving" :size="13" class="animate-spin" />
                        {{ saving ? 'Saving…' : 'Save changes' }}
                    </button>
                </div>
            </div>
        </Transition>
    </div>
</template>
