import '../css/app.css';
import { createPinia } from 'pinia';
import { createApp } from 'vue';
import { ShTailwind, tokenTheme } from '@iankibetsh/sh-tailwind';
import App from './App.vue';
import router from './router';

const app = createApp(App);

app.use(createPinia());
app.use(ShTailwind, {
    baseApiUrl: '/api/',
    authMode: 'bearer',
    tokenStorage: 'local',
    loginUrl: '/login',
    streamlineUrl: 'streamline',
    enableTableCache: true,
    tablePerPage: 10,
    // Token preset: components follow the brand colours (config/theme.php) and
    // dark mode. `theme` only tweaks the template's look on top of it.
    preset: tokenTheme,
    theme: {
        form: {
            input: 'block w-full rounded-xl border border-line-strong bg-surface px-3.5 py-2.5 text-sm text-fg shadow-sm placeholder:text-fg-subtle focus:border-primary focus:outline-none focus:ring-4 focus:ring-primary/15 disabled:cursor-not-allowed disabled:opacity-50',
            inputInvalid: 'block w-full rounded-xl border border-red-500 bg-surface px-3.5 py-2.5 text-sm text-fg shadow-sm placeholder:text-fg-subtle focus:border-red-500 focus:outline-none focus:ring-4 focus:ring-red-500/15',
            submitBtn: 'inline-flex w-full items-center justify-center gap-2 rounded-xl bg-primary px-4 py-3 text-sm font-semibold text-on-primary shadow-sm transition hover:bg-primary-hover focus:outline-none focus:ring-4 focus:ring-primary/25 disabled:cursor-not-allowed disabled:opacity-60',
        },
        inputs: {
            select: 'block w-full appearance-none rounded-xl border border-line-strong bg-surface px-3.5 py-2.5 pr-8 text-sm text-fg shadow-sm focus:border-primary focus:outline-none focus:ring-4 focus:ring-primary/15 disabled:opacity-50',
            phone: {
                wrapper: 'relative flex items-stretch rounded-xl border border-line-strong bg-surface shadow-sm focus-within:border-primary focus-within:ring-4 focus-within:ring-primary/15',
                trigger: 'flex shrink-0 cursor-pointer items-center gap-1.5 rounded-l-xl border-r border-line bg-muted px-3 py-2.5 text-sm text-fg-muted hover:bg-line focus:outline-none',
                input: 'block w-full rounded-r-xl border-0 bg-transparent px-3.5 py-2.5 text-sm text-fg placeholder:text-fg-subtle focus:outline-none focus:ring-0',
            },
        },
        table: {
            container: 'hidden overflow-x-auto rounded-2xl border border-line bg-surface shadow-sm md:block',
            cards: 'space-y-3 md:hidden',
            card: 'rounded-2xl border border-line bg-surface p-4',
            // rows with row-link: brand-tinted hover so they read as clickable
            trClickable: 'cursor-pointer transition-colors hover:bg-primary-soft/50',
            search: 'block w-full rounded-xl border border-line-strong bg-surface px-3.5 py-2.5 text-sm text-fg shadow-sm placeholder:text-fg-subtle focus:border-primary focus:outline-none focus:ring-4 focus:ring-primary/15 md:max-w-xs',
        },
        dialog: {
            panel: 'relative flex max-h-[90vh] w-full flex-col rounded-2xl border border-line bg-surface shadow-2xl outline-none',
        },
    },
    // URL popups, rendered by <ShPopups /> in App.vue (see .claude/skills/sh-tailwind-popups)
    popups: {
        ActivityLogDetails: () => import('@/pages/(admin)/activity-logs/components/ActivityLogDetails.vue'),
    },
});
app.use(router);

app.mount('#app');
