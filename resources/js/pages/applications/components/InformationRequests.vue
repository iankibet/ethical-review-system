<script setup>
import { ShForm } from '@iankibetsh/sh-tailwind';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    application: { type: Object, required: true },
    abilities: { type: Object, required: true },
});
const emit = defineEmits(['saved']);

const requests = computed(() => props.application.information_requests ?? []);
const isUnderReview = computed(() => props.application.status === 'under_review');
const canSend = computed(() => props.abilities.manage && (isUnderReview.value || props.application.status === 'submitted'));
const canSuggest = computed(() => props.abilities.suggest_information && isUnderReview.value);
const current = computed(() => requests.value.filter(item => !item.sent && item.version === props.application.version));
const earlier = computed(() => requests.value.filter(item => !current.value.includes(item)));
const selected = ref([]);
const formKey = ref(0);
const formData = ref(null);

const endpoint = name => `streamline?stream=ethics/applications&action=${name}&params[0]=${props.application.id}`;
const version = computed(() => ({ name: 'version', type: 'hidden', value: props.application.version }));
const reviewerFields = computed(() => [
    { name: 'message', label: 'What information is needed?', type: 'textarea', rows: 4, required: true },
    version.value,
]);
const secretariatFields = computed(() => [
    { name: 'message', label: 'Message to applicant', type: 'textarea', rows: 5, required: true },
    version.value,
]);

watch(() => [props.application.status, props.application.version], () => {
    selected.value = [];
    formData.value = null;
    formKey.value++;
});

function draftMessage() {
    formData.value = {
        message: current.value.filter(item => selected.value.includes(item.id)).map(item => item.message).join('\n\n'),
        version: props.application.version,
    };
    formKey.value++;
}

const includeRequests = data => ({ ...data, request_ids: selected.value });
</script>

<template>
    <section v-if="canSuggest || canSend || requests.length" class="rounded-2xl border border-line bg-surface p-5 sm:p-6">
        <h2 class="text-lg font-semibold text-fg">Information requests</h2>
        <p v-if="canSuggest" class="mt-1 text-sm text-fg-muted">Send a question to the Secretariat to include in its message to the applicant.</p>

        <ul v-if="current.length" class="mt-4 space-y-2">
            <li v-for="item in current" :key="item.id" class="flex items-start gap-3 rounded-lg border border-line p-3">
                <input v-if="canSend" v-model="selected" type="checkbox" :value="item.id" :aria-label="`Include question from ${item.reviewer}`" class="mt-1 accent-primary" />
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-primary-strong">{{ item.reviewer ? `${item.reviewer} · ` : '' }}Waiting for Secretariat</p>
                    <p class="mt-1 whitespace-pre-wrap break-words text-sm text-fg">{{ item.message }}</p>
                </div>
            </li>
        </ul>

        <div v-if="canSend" class="mt-5">
            <button v-if="current.length" type="button" :disabled="!selected.length"
                class="mb-4 rounded-lg border border-line px-3 py-2 text-sm font-semibold text-primary-strong disabled:opacity-50"
                @click="draftMessage">
                Use selected questions
            </button>
            <ShForm :key="formKey" :action="endpoint('requestInformation')" :fields="secretariatFields"
                :current-data="formData" :pre-submit="includeRequests" submit-label="Send to applicant"
                success-message="Request sent to applicant" @success="emit('saved')" />
        </div>

        <ShForm v-if="canSuggest" :key="application.version" class="mt-5" :action="endpoint('suggestInformation')"
            :fields="reviewerFields" submit-label="Send to Secretariat" success-message="Question sent to the Secretariat"
            @success="emit('saved')" />

        <details v-if="earlier.length" class="mt-4 border-t border-line pt-4 text-sm text-fg-muted">
            <summary class="cursor-pointer font-semibold">Earlier questions ({{ earlier.length }})</summary>
            <ul class="mt-3 space-y-3">
                <li v-for="item in earlier" :key="item.id">
                    <p class="text-xs font-medium">{{ item.reviewer ? `${item.reviewer} · ` : '' }}Version {{ item.version }} · {{ item.sent ? 'Sent to applicant' : 'Previous version' }}</p>
                    <p class="whitespace-pre-wrap break-words text-fg">{{ item.message }}</p>
                </li>
            </ul>
        </details>
    </section>
</template>
