<script setup>
import { useBreadcrumbLabel } from '@/lib/pageMeta';
import { useStreamline } from '@iankibetsh/sh-core';
import { ShDialogForm } from '@iankibetsh/sh-tailwind';
import { ArrowLeft, Building2, KeyRound, LoaderCircle, Mail, Pencil, Phone, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import { useRoute } from 'vue-router';

definePage({ meta: { title: 'Administrator details' } });

const route = useRoute();
const { getActionUrl, props } = useStreamline('admin/admins', Number(route.params.id));
const admin = computed(() => props.user);
const departments = computed(() => props.departments ?? []);

const initials = computed(() => admin.value?.name.split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase());
const detailFields = computed(() => [
    { name: 'name', label: 'Full name', required: true },
    { name: 'email', type: 'email', label: 'Email address', required: true },
    { name: 'phone', type: 'phone', label: 'Phone number', countryCode: 'KE', required: true },
    { name: 'department_id', type: 'select', label: 'Department', placeholder: 'Select department', options: departments.value },
]);
const passwordFields = [
    { name: 'password', type: 'password', label: 'New password', helper: 'Use at least 8 characters.', required: true },
    { name: 'password_confirmation', type: 'password', label: 'Confirm password', required: true },
];

const adminUpdated = (response) => { props.user = response.user; };

useBreadcrumbLabel(() => admin.value?.name);
</script>

<template>
    <div>
        <div v-if="!admin" class="grid min-h-[30rem] place-items-center text-fg-muted"><LoaderCircle :size="28" class="animate-spin" /></div>
        <section v-else>
            <RouterLink to="/admins" class="inline-flex items-center gap-2 text-sm font-semibold text-fg-muted hover:text-fg"><ArrowLeft :size="17" /> Back to administrators</RouterLink>

            <div class="mt-7 grid gap-6 lg:grid-cols-[minmax(0,1.1fr)_minmax(20rem,0.9fr)]">
                <article class="rounded-[1.5rem] border border-line bg-surface p-6 shadow-[0_24px_70px_-45px_rgba(15,35,30,0.45)] sm:p-8">
                    <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
                        <div class="flex items-center gap-4">
                            <span class="grid size-16 place-items-center rounded-2xl bg-primary-soft text-lg font-bold text-primary-strong">{{ initials }}</span>
                            <h1 class="text-3xl font-semibold text-fg">{{ admin.name }}</h1>
                        </div>
                        <ShDialogForm title="Edit administrator" :action="getActionUrl('saveDetails')" :fields="detailFields" :current-data="admin" submit-label="Save changes" success-message="Administrator updated" btn-class="inline-flex items-center justify-center gap-2 rounded-xl border border-line-strong bg-surface px-4 py-2.5 text-sm font-semibold text-fg-muted hover:border-fg-subtle" @success="adminUpdated">
                            <template #trigger><Pencil :size="17" /> Edit details</template>
                        </ShDialogForm>
                    </div>

                    <dl class="mt-8 divide-y divide-line border-t border-line">
                        <div class="flex items-center gap-4 py-5"><Mail :size="19" class="text-fg-subtle" /><div><dt class="text-xs uppercase tracking-wider text-fg-subtle">Email</dt><dd class="mt-1 text-sm font-medium text-fg">{{ admin.email }}</dd></div></div>
                        <div class="flex items-center gap-4 py-5"><Phone :size="19" class="text-fg-subtle" /><div><dt class="text-xs uppercase tracking-wider text-fg-subtle">Phone</dt><dd class="mt-1 text-sm font-medium text-fg">{{ admin.phone }}</dd></div></div>
                        <div class="flex items-center gap-4 py-5"><Building2 :size="19" class="text-fg-subtle" /><div><dt class="text-xs uppercase tracking-wider text-fg-subtle">Department</dt><dd class="mt-1 text-sm font-medium text-fg">{{ admin.department?.name || 'Not assigned' }}</dd></div></div>
                        <div class="flex items-center gap-4 py-5"><ShieldCheck :size="19" class="text-fg-subtle" /><div><dt class="text-xs uppercase tracking-wider text-fg-subtle">Role</dt><dd class="mt-1 text-sm font-medium capitalize text-fg">{{ admin.role.replaceAll('_', ' ') }}</dd></div></div>
                    </dl>
                </article>

                <article class="rounded-[1.5rem] border border-line bg-surface p-6 sm:p-8">
                    <span class="grid size-11 place-items-center rounded-xl bg-muted text-fg"><KeyRound :size="21" /></span>
                    <h2 class="mt-5 text-xl font-semibold text-fg">Reset password</h2>
                    <p class="mt-2 text-sm leading-6 text-fg-muted">Set a new password for this administrator. Their current password is not required.</p>
                    <ShDialogForm title="Reset administrator password" :action="getActionUrl('resetPassword')" :fields="passwordFields" :current-data="{ id: admin.id }" submit-label="Update password" success-message="Administrator password updated" btn-class="mt-6 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-primary px-4 py-3 text-sm font-semibold text-on-primary transition hover:bg-primary-hover">
                        <template #trigger><KeyRound :size="17" /> Reset password</template>
                    </ShDialogForm>
                </article>
            </div>
        </section>
    </div>
</template>
