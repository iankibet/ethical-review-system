// App identity + role helpers shared by the layouts and router.

// From <meta name="application-name"> (config('app.name')), so renaming the
// app needs no frontend rebuild.
export const appName = document.querySelector('meta[name="application-name"]')?.content || 'Workspace';

export const initialsOf = (name, fallback = 'U') => name
    ?.split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase() || fallback;

export const appInitials = initialsOf(appName, 'A');

// Roles that get the admin workspace (sidebar layout + /admin-only routes).
// Everyone else (e.g. self-registered `client`s) gets the client layout.
export const ADMIN_ROLES = ['admin', 'super_admin'];
export const isAdminUser = (user) => ADMIN_ROLES.includes(user?.role);

export const homePathFor = (user) => (
    !isAdminUser(user) || user?.permissions?.includes('ethics.access') ? '/applications' : '/users'
);
