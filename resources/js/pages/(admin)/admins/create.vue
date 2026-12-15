<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShForm } from '@iankibetsh/sh-tailwind';
import { ArrowLeft } from '@lucide/vue';
import { useRouter } from 'vue-router';

definePage({ title: 'Add admin' });

const user = useUserStore();
const router = useRouter();
const fields = [
    { name: 'name', label: 'Full name', required: true },
    { name: 'email', label: 'Email address', required: true },
    { name: 'phone', label: 'Phone number', countryCode: 'KE', required: true },
    {
        name: 'department_id',
        label: 'Department',
        placeholder: 'Select a department',
        helper: 'The department determines the administrator’s permissions.',
        options: { url: 'admin/admins:createDepartmentOptions' },
        required: true,
    },
    { name: 'password', label: 'Initial password', autocomplete: 'new-password', helper: 'Use at least 8 characters.', required: true },
    { name: 'password_confirmation', label: 'Confirm password', autocomplete: 'new-password', required: true },
];

function adminCreated() {
    if (user.isAllowedTo('admins.list')) return router.push('/admins');
}
</script>

<template>
    <section v-if="user.isAllowedTo('admins.create')" class="max-w-2xl space-y-5">
        <RouterLink v-if="user.isAllowedTo('admins.list')" to="/admins" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg">
            <ArrowLeft :size="17" /> Back to administrators
        </RouterLink>
        <div class="rounded-2xl border border-line bg-surface p-6 sm:p-8">
            <ShForm
                action="admin/admins:create"
                :fields="fields"
                submit-label="Add admin"
                success-message="Administrator added"
                @success="adminCreated"
            />
        </div>
    </section>
    <p v-else class="text-fg-muted">Your account does not have permission to add administrators.</p>
</template>
