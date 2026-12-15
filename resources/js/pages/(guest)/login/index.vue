<script setup>
import { getAuthStrategy, useUserStore } from '@iankibetsh/sh-core';
import { ShForm } from '@iankibetsh/sh-tailwind';
import { useRoute, useRouter } from 'vue-router';
import { appName, homePathFor } from '@/lib/app';
import GoogleAuth from '@/components/GoogleAuth.vue';
import PasskeyLogin from '@/components/PasskeyLogin.vue';
import { withRecaptcha } from '@/lib/recaptcha';
import { getRememberedEmail, rememberEmail, syncPasskeyAvailability } from '@/lib/rememberedAccount';

definePage({
    meta: {
        title: 'Sign in',
        heading: { eyebrow: 'Welcome back', title: 'Sign in to continue', description: `Use your account to open ${appName}.` },
        switch: { prompt: `New to ${appName}?`, label: 'Create an account', to: '/register' },
    },
});

const route = useRoute();
const router = useRouter();
const userStore = useUserStore();

const fields = [
    { name: 'email', type: 'email', label: 'Email address', placeholder: 'you@example.com', required: true, value: getRememberedEmail(), props: { autocomplete: 'email webauthn' } },
    { name: 'password', type: 'password', label: 'Password', placeholder: 'Enter your password', required: true },
];

const loggedIn = async (response) => {
    rememberEmail(response.user?.email);
    syncPasskeyAvailability(response.user?.email, response.has_passkeys);
    getAuthStrategy().setToken(response.token);
    await userStore.fetchUser('auth/user:current');
    if (route.query.redirect === '/reviewer-invitation' && route.hash) {
        await router.replace({ path: '/reviewer-invitation', hash: route.hash });
        return;
    }
    await router.replace(route.query.redirect || homePathFor(userStore.user));
};

const addRecaptcha = (data) => withRecaptcha(data, 'login');
</script>

<template>
    <div>
        <PasskeyLogin @success="loggedIn" />
        <GoogleAuth context="signin" @success="loggedIn" />

        <ShForm
            action="auth/guest:login"
            :fields="fields"
            :pre-submit="addRecaptcha"
            submit-label="Sign in"
            retain-data
            @success="loggedIn"
        />
    </div>
</template>
