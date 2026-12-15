import {
    Building2,
    Files,
    ListChecks,
    Settings,
    ScrollText,
    Users,
} from '@lucide/vue';

// Admin sidebar, grouped. Groups are always-visible section headings; items
// nest up to three levels with `children` (a parent has no `path`, it toggles).
// Items the user lacks the `permission` for are hidden; a parent or group with
// nothing visible left disappears. The branch holding the current page opens
// itself; in the collapsed rail a parent's children show in a flyout.
//
//   { label: 'Notifications', icon: Bell, children: [
//       { label: 'Inbox', path: '/notifications/all' },
//       { label: 'Settings', children: [
//           { label: 'Message templates', path: '/notifications', permission: 'notifications.list' },
//       ] },
//   ] }
export const menuGroups = [
    {
        label: 'Workspace',
        items: [
            { label: 'Ethics applications', path: '/applications', icon: Files, permission: 'ethics.access' },
            {
                label: 'Users',
                icon: Users,
                children: [
                    { label: 'All accounts', path: '/users', permission: 'users.list' },
                    { label: 'Clients', path: '/users/clients', permission: 'users.list' },
                    { label: 'Reviewers', path: '/reviewers', permission: 'ethics.manage' },
                    {
                        label: 'Admins',
                        children: [
                            { label: 'All admins', path: '/admins', permission: 'admins.list' },
                            { label: 'Add admin', path: '/admins/create', permission: 'admins.create' },
                        ],
                    },
                ],
            },
        ],
    },
    {
        label: 'Administration',
        items: [
            { label: 'Departments', path: '/departments', icon: Building2, permission: 'departments.list' },
        ],
    },
    {
        label: 'Activity',
        items: [
            { label: 'Activity logs', path: '/activity-logs', icon: ScrollText, permission: 'activity_logs.list' },
        ],
    },
    {
        label: 'Configuration',
        items: [
            { label: 'Application form', path: '/application-form', icon: ListChecks, permission: 'ethics.configure' },
            {
                label: 'Settings',
                icon: Settings,
                children: [
                    // Core shows if any of its tabs is allowed (only one tab so far)
                    { label: 'Core', path: '/settings/core', permission: 'settings.notification_messages.list' },
                ],
            },
        ],
    },
];

export default menuGroups;
