<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { MapPin, Plus, Trash2, UserPlus, Users } from '@lucide/vue';
import { computed, nextTick } from 'vue';

const props = defineProps({
    modelValue: { type: Object, default: null },
    fieldId: { type: String, required: true },
});
const emit = defineEmits(['update:modelValue']);
const userStore = useUserStore();
const investigators = computed(() => props.modelValue?.investigators ?? []);
const sites = computed(() => props.modelValue?.sites ?? []);
const principalId = computed(() => props.modelValue?.principal_id ?? null);
const profile = computed(() => userStore.user);
const canAddMyself = computed(() => profile.value?.name && !investigators.value.some(person =>
    (person.name && person.name === profile.value.name) || (person.email && person.email === profile.value.email),
));

function update(patch) {
    emit('update:modelValue', {
        investigators: investigators.value,
        sites: sites.value,
        principal_id: principalId.value,
        ...patch,
    });
}

async function addInvestigator(myself = false) {
    const id = crypto.randomUUID();
    const person = {
        id,
        name: myself ? profile.value.name : '',
        email: myself ? profile.value.email ?? '' : '',
        institution: '',
    };
    const first = investigators.value.length === 0;

    update({
        investigators: [...investigators.value, person],
        principal_id: first ? id : principalId.value,
        sites: first ? sites.value.map(site => ({ ...site, investigator_id: site.investigator_id || id })) : sites.value,
    });

    await nextTick();
    document.getElementById(`${props.fieldId}-${id}-${myself ? 'institution' : 'name'}`)?.focus();
}

function updateInvestigator(id, key, value) {
    update({ investigators: investigators.value.map(person => person.id === id ? { ...person, [key]: value } : person) });
}

function removeInvestigator(id) {
    const remaining = investigators.value.filter(person => person.id !== id);
    const replacement = remaining.length === 1 ? remaining[0].id : null;
    update({
        investigators: remaining,
        principal_id: principalId.value === id ? replacement : principalId.value,
        sites: sites.value.map(site => site.investigator_id === id ? { ...site, investigator_id: replacement } : site),
    });
}

async function addSite() {
    const id = crypto.randomUUID();
    update({ sites: [...sites.value, {
        id, name: '', country: '', investigator_id: principalId.value, participant_count: null, hospital: '',
    }] });
    await nextTick();
    document.getElementById(`${props.fieldId}-${id}-name`)?.focus();
}

function updateSite(id, key, value) {
    update({ sites: sites.value.map(site => site.id === id ? { ...site, [key]: value } : site) });
}
</script>

<template>
    <div class="space-y-5">
        <section class="rounded-xl border border-line bg-surface p-4 sm:p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex items-start gap-3">
                    <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary-soft text-primary-strong"><Users :size="18" /></span>
                    <div>
                        <h3 class="font-semibold text-fg">Investigators</h3>
                        <p class="mt-0.5 text-sm text-fg-muted">Choose one person to lead the study.</p>
                    </div>
                </div>
                <button v-if="canAddMyself && investigators.length < 30" type="button" class="team-button" @click="addInvestigator(true)">
                    <UserPlus :size="16" /> Add myself
                </button>
            </div>

            <fieldset class="mt-4 space-y-3">
                <legend class="sr-only">Investigators and principal investigator selection</legend>
                <p v-if="!investigators.length" class="rounded-lg bg-muted px-3 py-2 text-sm text-fg-muted">Add the people carrying out this study.</p>

                <div v-for="(person, index) in investigators" :key="person.id" class="space-y-3 rounded-xl border border-line p-3 sm:p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-fg">Investigator {{ index + 1 }}</p>
                        <div class="flex items-center gap-2">
                            <label class="inline-flex items-center gap-1.5 rounded-full border border-line px-2.5 py-1 text-xs font-medium text-fg" :class="person.id === principalId ? 'bg-primary-soft text-primary-strong' : ''">
                                <input type="radio" :name="`${fieldId}-principal`" :checked="person.id === principalId" class="accent-primary"
                                    :aria-label="`Set ${person.name || 'investigator ' + (index + 1)} as principal investigator`" @change="update({ principal_id: person.id })" />
                                Principal investigator
                            </label>
                            <button type="button" class="team-icon" :aria-label="`Remove investigator ${index + 1}`" @click="removeInvestigator(person.id)"><Trash2 :size="16" /></button>
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="team-label sm:col-span-2">Full name
                            <input :id="`${fieldId}-${person.id}-name`" :value="person.name" class="team-input" type="text" maxlength="255" aria-required="true" autocomplete="off"
                                @input="updateInvestigator(person.id, 'name', $event.target.value)" />
                        </label>
                        <label class="team-label">Email <span class="font-normal text-fg-muted">· optional</span>
                            <input :value="person.email" class="team-input" type="email" maxlength="255" autocomplete="off"
                                @input="updateInvestigator(person.id, 'email', $event.target.value)" />
                        </label>
                        <label class="team-label">Institution <span class="font-normal text-fg-muted">· optional</span>
                            <input :id="`${fieldId}-${person.id}-institution`" :value="person.institution" class="team-input" type="text" maxlength="255" autocomplete="off"
                                @input="updateInvestigator(person.id, 'institution', $event.target.value)" />
                        </label>
                    </div>
                </div>
                <button v-if="investigators.length < 30" type="button" class="team-button" @click="addInvestigator()"><Plus :size="16" /> Add investigator</button>
            </fieldset>
        </section>

        <section class="rounded-xl border border-line bg-surface p-4 sm:p-5">
            <div class="flex items-start gap-3">
                <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary-soft text-primary-strong"><MapPin :size="18" /></span>
                <div>
                    <h3 class="font-semibold text-fg">Study sites</h3>
                    <p class="mt-0.5 text-sm text-fg-muted">Add the locations where the study will take place, if applicable.</p>
                </div>
            </div>

            <div class="mt-4 space-y-3">
                <div v-for="(site, index) in sites" :key="site.id" class="space-y-3 rounded-xl border border-line p-3 sm:p-4">
                    <div class="flex items-center justify-between">
                        <h4 class="text-sm font-semibold text-fg">Site {{ index + 1 }}</h4>
                        <button type="button" class="team-icon" :aria-label="`Remove site ${index + 1}`" @click="update({ sites: sites.filter(item => item.id !== site.id) })"><Trash2 :size="16" /></button>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="team-label">Site name
                            <input :id="`${fieldId}-${site.id}-name`" :value="site.name" class="team-input" type="text" maxlength="255" aria-required="true"
                                @input="updateSite(site.id, 'name', $event.target.value)" />
                        </label>
                        <label class="team-label">Country <span class="font-normal text-fg-muted">· optional</span>
                            <input :value="site.country" class="team-input" type="text" maxlength="255"
                                @input="updateSite(site.id, 'country', $event.target.value)" />
                        </label>
                        <label class="team-label sm:col-span-2">Responsible investigator
                            <select :value="site.investigator_id ?? ''" class="team-input" aria-required="true"
                                @change="updateSite(site.id, 'investigator_id', $event.target.value || null)">
                                <option value="">{{ investigators.length ? 'Choose an investigator' : 'Add an investigator first' }}</option>
                                <option v-for="(person, personIndex) in investigators" :key="person.id" :value="person.id">
                                    {{ person.name || `Investigator ${personIndex + 1}` }}
                                </option>
                            </select>
                        </label>
                    </div>
                    <details class="text-sm text-fg-muted" :open="!!(site.hospital || site.participant_count !== null && site.participant_count !== undefined)">
                        <summary class="cursor-pointer font-medium">Optional site details</summary>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <label class="team-label">Expected number of participants
                                <input :value="site.participant_count" class="team-input" type="number" min="0" max="1000000000" step="1"
                                    @input="updateSite(site.id, 'participant_count', $event.target.value === '' ? null : $event.target.valueAsNumber)" />
                            </label>
                            <label class="team-label">Affiliated hospital name and address
                                <input :value="site.hospital" class="team-input" type="text" maxlength="500"
                                    @input="updateSite(site.id, 'hospital', $event.target.value)" />
                            </label>
                        </div>
                    </details>
                </div>

                <button v-if="sites.length < 50" type="button" class="team-button" @click="addSite"><Plus :size="16" /> Add site</button>
            </div>
        </section>
    </div>
</template>

<style scoped>
@reference '../../../../css/app.css';
.team-button {
    @apply inline-flex items-center gap-2 rounded-lg border border-line px-3 py-2 text-sm font-semibold text-primary-strong hover:bg-primary-soft focus-visible:outline-2 focus-visible:outline-primary;
}
.team-label {
    @apply block text-sm font-medium text-fg;
}
.team-input {
    @apply mt-1.5 block w-full rounded-lg border border-line bg-surface px-3 py-2 text-sm text-fg focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20;
}
.team-icon {
    @apply rounded-lg p-1.5 text-fg-muted hover:bg-muted focus-visible:outline-2 focus-visible:outline-primary;
}
</style>
