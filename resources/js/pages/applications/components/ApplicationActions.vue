<script setup>
import { ShForm } from '@iankibetsh/sh-tailwind';
import { computed } from 'vue';
import InformationRequests from './InformationRequests.vue';
import { documentsField, options, pathways, statuses } from '../labels';

const props = defineProps({
    application: { type: Object, required: true },
    abilities: { type: Object, required: true },
});
const emit = defineEmits(['saved']);

const underReview = computed(() => props.application.status === 'under_review');
const atIntake = computed(() => props.application.status === 'submitted');
const canRespond = computed(() => props.abilities.respond && [
    'intake_information_needed', 'review_information_needed', 'conditional_approval', 'deferred',
].includes(props.application.status));

function action(name) {
    return `streamline?stream=ethics/applications&action=${name}&params[0]=${props.application.id}`;
}

const text = (id, label, helper) => ({ name: 'message', id, label, type: 'textarea', rows: 4, required: true, helper });
const version = computed(() => ({ name: 'version', type: 'hidden', value: props.application.version }));
const decisionFields = computed(() => {
    const pathway = props.application.pathway;
    const outcomes = ['conditional_approval', 'deferred'];
    if (pathway === 'exempt') outcomes.unshift('exempt_determination');
    else outcomes.unshift('approved');
    if (pathway === 'full_committee') outcomes.push('not_approved');

    return [
        { name: 'outcome', label: 'Outcome', options: options(Object.fromEntries(outcomes.map(key => [key, statuses[key]]))), required: true },
        text('decision-message', 'Decision and instructions', 'The applicant will see this message. Include any conditions and the next steps.'),
        ...(pathway === 'full_committee' ? [
            { name: 'meeting_reference', label: 'Committee meeting reference', required: true },
            { name: 'quorum', label: 'Quorum', options: [{ value: 'confirmed', label: 'Quorum confirmed in the meeting record' }], required: true },
        ] : []),
        { name: 'letter', label: 'Signed decision letter', type: 'file', accept: '.pdf', helper: 'Optional PDF, up to 8 MB.' },
        version.value,
    ];
});
</script>

<template>
    <div class="min-w-0 space-y-4">
        <InformationRequests v-if="!abilities.respond" :application="application" :abilities="abilities" @saved="emit('saved')" />
        <section v-if="abilities.confirm_conflict && underReview" class="rounded-2xl border border-line bg-surface p-5">
            <h2 class="mb-2 font-semibold text-fg">Declare conflicts of interest</h2>
            <p class="mb-4 text-sm text-fg-muted">Declare any conflict before opening the protocol and supporting documents.</p>
            <ShForm
                :action="action('declareConflict')"
                :fields="[{ name: 'conflict', label: 'Declaration', required: true, options: [{ value: 'clear', label: 'I have no conflict of interest' }, { value: 'recused', label: 'I have a conflict and recuse myself' }] }]"
                submit-label="Save declaration"
                @success="emit('saved')"
            />
        </section>

        <section v-if="canRespond" class="rounded-2xl border border-line bg-surface p-5">
            <h2 class="mb-4 font-semibold text-fg">Respond to Busara</h2>
            <ShForm
                :key="application.version"
                :action="action('respond')"
                :fields="[text('applicant-response', 'Your response'), { ...documentsField, label: 'Revised or additional documents' }, version]"
                submit-label="Send response"
                success-message="Response submitted"
                @success="emit('saved')"
            />
        </section>

        <section v-if="abilities.manage && (atIntake || underReview)" class="rounded-2xl border border-line bg-surface p-5">
            <h2 class="mb-4 font-semibold text-fg">{{ atIntake ? 'Screen application' : 'Review pathway' }}</h2>
            <ShForm
                :key="application.pathway + application.status"
                :action="action('screen')"
                :fields="[{ name: 'pathway', label: 'Confirmed pathway', options: options(pathways), value: application.pathway, required: true }]"
                :submit-label="atIntake ? 'Accept for review' : 'Update pathway'"
                @success="emit('saved')"
            />
        </section>

        <section v-if="application.reviewers?.length || (abilities.manage && underReview)" class="rounded-2xl border border-line bg-surface p-5">
            <div class="mb-3 flex items-start justify-between gap-3">
                <h2 class="font-semibold text-fg">Reviewers</h2>
                <RouterLink v-if="abilities.manage" to="/reviewers" class="text-xs font-semibold text-primary-strong">Reviewer directory</RouterLink>
            </div>
            <ul v-if="application.reviewers?.length" class="mb-4 divide-y divide-line">
                <li v-for="reviewer in application.reviewers" :key="reviewer.id" class="flex justify-between gap-3 py-2 text-sm">
                    <div class="min-w-0">
                        <p class="break-words font-medium text-fg">{{ reviewer.name }}</p>
                        <p v-if="reviewer.independent" class="text-xs text-fg-muted">Independent reviewer</p>
                    </div>
                    <span class="text-right text-fg-muted">{{ reviewer.submitted_review ? 'Review submitted' : { pending: 'Declaration pending', clear: 'Ready to review', recused: 'Recused' }[reviewer.conflict] }}</span>
                </li>
            </ul>
            <ShForm
                v-if="abilities.manage && underReview"
                :action="action('assign')"
                :fields="[{ name: 'reviewer_id', label: 'Appoint a reviewer', options: { url: action('reviewerOptions') }, required: true }]"
                submit-label="Assign reviewer"
                success-message="Reviewer assigned"
                @success="emit('saved')"
            />
        </section>

        <section v-if="abilities.review && underReview" class="rounded-2xl border border-line bg-surface p-5">
            <h2 class="mb-4 font-semibold text-fg">Review version {{ application.version }}</h2>
            <ShForm
                :key="application.version"
                :action="action('review')"
                :fields="[text('review-message', 'Review and requested changes', 'Assess scientific merit, participant risks, consent and data protection. This review is internal.'), version]"
                submit-label="Submit review"
                @success="emit('saved')"
            />
        </section>

        <section v-if="abilities.decide && underReview" class="rounded-2xl border border-line bg-surface p-5">
            <h2 class="mb-4 font-semibold text-fg">Record official decision</h2>
            <ShForm
                :key="application.version + application.pathway"
                :action="action('decide')"
                :fields="decisionFields"
                submit-label="Record and notify applicant"
                @success="emit('saved')"
            />
        </section>
    </div>
</template>
