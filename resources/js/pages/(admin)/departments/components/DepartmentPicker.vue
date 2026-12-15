<script setup>
import { Building2, Search } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import { useDropdown } from '@/composables/useDropdown';

// Searchable department dropdown: used to switch department and to pick a
// department to copy permissions from. Scales to hundreds of departments.
const props = defineProps({
    departments: { type: Array, default: () => [] },
    currentId: { type: Number, default: null },
    align: { type: String, default: 'left' },
    emptyText: { type: String, default: 'No other departments.' },
});
const emit = defineEmits(['select', 'open']);

const { open, root, toggle } = useDropdown();
const query = ref('');
const input = ref(null);

const filtered = computed(() => {
    const q = query.value.trim().toLowerCase();
    return props.departments
        .filter((department) => department.id !== props.currentId)
        .filter((department) => !q || department.name.toLowerCase().includes(q));
});

watch(open, async (value) => {
    if (!value) return;
    query.value = '';
    emit('open');
    await nextTick();
    input.value?.focus();
});

const pick = (department) => {
    open.value = false;
    emit('select', department);
};
</script>

<template>
    <div ref="root" class="relative">
        <span @click.stop="toggle"><slot name="trigger" :open="open" /></span>

        <Transition enter-active-class="transition duration-150" enter-from-class="translate-y-1 opacity-0" leave-active-class="transition duration-100" leave-to-class="translate-y-1 opacity-0">
            <div
                v-if="open"
                class="absolute z-40 mt-2 w-80 max-w-[calc(100vw-2.5rem)] overflow-hidden rounded-2xl border border-line bg-surface shadow-2xl shadow-black/10"
                :class="align === 'right' ? 'right-0' : 'left-0'"
            >
                <label class="relative block border-b border-line">
                    <Search :size="16" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-fg-subtle" />
                    <input ref="input" v-model="query" type="search" placeholder="Search departments" class="w-full bg-transparent py-3 pl-10 pr-3 text-sm text-fg outline-none placeholder:text-fg-subtle" @keydown.enter.prevent="filtered[0] && pick(filtered[0])">
                </label>
                <ul class="max-h-80 overflow-y-auto p-1.5" role="listbox">
                    <li v-for="department in filtered" :key="department.id">
                        <button type="button" class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left transition hover:bg-muted" @click="pick(department)">
                            <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-primary-soft text-primary-strong"><Building2 :size="15" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-semibold text-fg">{{ department.name }}</span>
                                <span class="block text-xs text-fg-subtle">{{ department.users_count }} {{ department.users_count === 1 ? 'member' : 'members' }} · {{ department.permissions_count }} modules</span>
                            </span>
                        </button>
                    </li>
                    <li v-if="!filtered.length" class="px-3 py-6 text-center text-sm text-fg-subtle">{{ query ? 'No matching departments.' : emptyText }}</li>
                </ul>
            </div>
        </Transition>
    </div>
</template>
