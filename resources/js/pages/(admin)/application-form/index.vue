<script setup>
import { shApis, useUserStore } from '@iankibetsh/sh-core';
import { ShForm } from '@iankibetsh/sh-tailwind';
import { markRaw, onMounted, ref } from 'vue';
import FormDefinition from './components/FormDefinition.vue';

definePage({ title: 'Application form' });

const user = useUserStore();
const form = ref(null);
const error = ref('');
const fields = [
    { name: 'steps', label: false, component: markRaw(FormDefinition) },
    { name: 'base_version', type: 'hidden' },
];

onMounted(async () => {
    if (!user.isAllowedTo('ethics.configure')) return;
    try {
        const { data } = await shApis.doPost('ethics/forms:current');
        form.value = data.form;
    } catch {
        error.value = 'Unable to load the application form.';
    }
});

function showError(reason) {
    const invalid = reason.response?.data?.errors ?? {};
    error.value = Object.values(invalid)[0]?.[0] ?? 'Unable to publish the application form.';
}
</script>

<template>
    <section v-if="user.isAllowedTo('ethics.configure')" class="space-y-5">
        <header class="rounded-2xl border border-line bg-surface p-6">
            <h1 class="text-3xl font-semibold tracking-tight text-fg">Application form</h1>
            <p class="mt-2 text-sm text-fg-muted">Set the steps, questions, and document checklist applicants see.</p>
            <p v-if="form" class="mt-3 text-sm font-semibold text-primary-strong">Published version {{ form.id }}</p>
        </header>

        <p v-if="error" role="alert" class="rounded-lg border border-line bg-surface p-3 text-sm text-red-700 dark:text-red-300">{{ error }}</p>
        <ShForm v-if="form" :key="form.id" action="ethics/forms:publish" :fields="fields"
            :current-data="{ steps: form.steps, base_version: form.id }" :hidden-id="false"
            retain-data class="rounded-2xl border border-line bg-surface p-5"
            submit-label="Publish for new applications" success-message="New form version published"
            @success="result => { form = result.form; error = ''; }" @error="showError" />
        <p v-else-if="!error" role="status" class="text-sm text-fg-muted">Loading form…</p>
    </section>
    <p v-else class="text-fg-muted">Your account does not have permission to configure the application form.</p>
</template>
