<script setup>
import { getAuthStrategy, useUserStore } from '@iankibetsh/sh-core';
import { ShForm } from '@iankibetsh/sh-tailwind';
import { useRoute, useRouter } from 'vue-router';
import { appName, homePathFor } from '@/lib/app';
import GoogleAuth from '@/components/GoogleAuth.vue';
import { withRecaptcha } from '@/lib/recaptcha';
import { rememberEmail, syncPasskeyAvailability } from '@/lib/rememberedAccount';

definePage({
    meta: {
        title: 'Create account',
        heading: { eyebrow: 'Create account', title: `Join ${appName}`, description: 'Register once, then continue straight into your account.' },
        switch: { prompt: 'Already registered?', label: 'Sign in', to: '/login' },
    },
});

const router = useRouter();
const route = useRoute();
const userStore = useUserStore();

const fields = [
    { name: 'name', label: 'Full name', placeholder: 'Your full name', required: true },
    { name: 'email', type: 'email', label: 'Email address', placeholder: 'you@example.com', required: true },
    { name: 'phone', type: 'phone', label: 'Phone number', countryCode: 'KE', required: true },
    { name: 'password', type: 'password', label: 'Password', helper: 'Use at least 8 characters.', required: true },
    { name: 'password_confirmation', type: 'password', label: 'Confirm password', required: true },
];

const registered = async (response) => {
    rememberEmail(response.user?.email);
    syncPasskeyAvailability(response.user?.email, response.has_passkeys);
    getAuthStrategy().setToken(response.token);
    await userStore.fetchUser('auth/user:current');
    const redirect = route.query.redirect;
    await router.replace(['/applications/new', '/reviewer-invitation'].includes(redirect)
        ? redirect
        : homePathFor(userStore.user));
};

const addRecaptcha = (data) => withRecaptcha(data, 'register');
</script>

<template>
    <div>
        <GoogleAuth context="signup" @success="registered" />

        <ShForm
            action="auth/guest:register"
            :fields="fields"
            :pre-submit="addRecaptcha"
            submit-label="Create account"
            retain-data
            @success="registered"
        />
    </div>
</template>
