<script setup>
defineProps({ team: { type: Object, default: null } });
</script>

<template>
    <div class="space-y-4 text-sm text-fg-muted">
        <div>
            <p class="font-medium text-fg">Investigators</p>
            <ul v-if="team?.investigators?.length" class="mt-1 space-y-1">
                <li v-for="person in team.investigators" :key="person.id" class="break-words">
                    {{ person.name || 'Unnamed investigator' }}
                    <span v-if="person.id === team.principal_id" class="font-medium text-primary-strong"> · Principal investigator</span>
                    <span v-if="person.institution"> · {{ person.institution }}</span>
                    <span v-if="person.email"> · {{ person.email }}</span>
                </li>
            </ul>
            <p v-else class="mt-1">No investigators added.</p>
        </div>
        <div>
            <p class="font-medium text-fg">Study sites</p>
            <ul v-if="team?.sites?.length" class="mt-1 space-y-2">
                <li v-for="site in team.sites" :key="site.id" class="break-words">
                    <p>{{ site.name || 'Unnamed site' }}<span v-if="site.country"> · {{ site.country }}</span></p>
                    <p>Responsible investigator: {{ team.investigators?.find(person => person.id === site.investigator_id)?.name || 'Unassigned' }}</p>
                    <p v-if="site.participant_count != null">Expected participants: {{ site.participant_count }}</p>
                    <p v-if="site.hospital">Affiliated hospital: {{ site.hospital }}</p>
                </li>
            </ul>
            <p v-else class="mt-1">No sites added.</p>
        </div>
    </div>
</template>
