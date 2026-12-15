<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShTable } from '@iankibetsh/sh-tailwind';
import { computed } from 'vue';

const props = defineProps({ clientsOnly: Boolean });
const user = useUserStore();

const columns = computed(() => [
    { name: 'name', label: 'Name' },
    { name: 'email', label: 'Email address' },
    { name: 'phone', label: 'Phone' },
    ...(!props.clientsOnly ? [{ name: 'role', label: 'Role' }] : []),
    { name: 'created_at', label: 'Joined', format: 'date' },
]);
</script>

<template>
    <section v-if="user.isAllowedTo('users.list')" class="rounded-[1.5rem] border border-line bg-surface p-4 sm:p-6">
        <ShTable
            :endpoint="clientsOnly ? 'admin/users:clients' : 'admin/users:list'"
            :columns="columns"
            :search-placeholder="clientsOnly ? 'Search by name, email, or phone' : 'Search by name, email, phone, or role'"
            sort-by="created_at"
            sort-method="desc"
            :empty-message="clientsOnly ? 'No clients found.' : 'No accounts found.'"
            :cache="!clientsOnly"
        />
    </section>
    <p v-else class="text-fg-muted">Your account does not have access to this directory.</p>
</template>
