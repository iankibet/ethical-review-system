<script setup>
import { useUserStore } from '@iankibetsh/sh-core';
import { ShSilentAction } from '@iankibetsh/sh-tailwind';
import { useRouter } from 'vue-router';

definePage({ title: 'New ethics application' });

const user = useUserStore();
const router = useRouter();
</script>

<template>
    <section class="max-w-2xl rounded-2xl border border-line bg-surface p-6 sm:p-8">
        <h1 class="text-3xl font-semibold tracking-tight text-fg">Start an ethics application</h1>
        <template v-if="user.isAllowedTo('ethics.apply')">
            <p class="mt-3 text-fg-muted">Create a draft for your study. You can return to finish it from My applications.</p>
            <ShSilentAction
                url="ethics/drafts:start"
                disable-success-message
                btn-class="mt-6 inline-flex min-h-11 items-center rounded-xl bg-primary px-4 py-2.5 text-sm font-semibold text-on-primary hover:bg-primary-hover"
                @success="result => router.replace(`/applications/drafts/${result.data.id}`)"
            >
                Create draft
            </ShSilentAction>
        </template>
        <p v-else class="mt-3 text-fg-muted">Your account does not have permission to start an ethics application.</p>
    </section>
</template>
