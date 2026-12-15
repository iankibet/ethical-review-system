# AGENTS.md — sh-tailwind-laravel

Instructions for AI coding assistants (ChatGPT/Codex, Claude, Grok, Cursor, Copilot)
working in this repository. `CLAUDE.md`, `.github/copilot-instructions.md` and
`.cursor/rules/` point back here. Detailed guides live in `.claude/skills/` (plain
Markdown, open them directly), and the packages ship their own API docs.

This is a **Laravel 13 + Vue 3 SPA** built on the **sh stack**:

| Layer | Package | Role |
|---|---|---|
| Transport | `iankibet/laravel-streamline` | Replaces controllers/`routes/api.php` with `Stream` classes |
| Backend helpers | `iankibet/shbackend` | Permissions, `tableResponse()`, activity logs, notifications |
| Frontend core | `@iankibetsh/sh-core` | `useStreamline`, `shApis`, auth, `useUserStore`, toasts (`shRepo`) |
| Frontend UI | `@iankibetsh/sh-tailwind` | Forms, tables, dialogs/drawers, URL popups, action buttons |

## The golden rules

1. **Always use Streamline for the app's own client↔server actions.** A new server
   action is a public method on an `App\Streams\**\*Stream` class, addressed from the
   client as `folder/class:method`. No resource controllers or `routes/api.php`
   entries for things the SPA calls.

   Routes/controllers stay right for non-Streamline traffic: inbound webhooks,
   file downloads / streamed responses, browser redirect ceremonies (OAuth, WebAuthn:
   see `PasskeyController`), and plain-REST clients. Put them in `routes/web.php`
   (or a dedicated file) and note why it can't be a Stream.

2. **Use the sh-tailwind components, never hand-rolled UI:**

   | Need | Use | Never |
   |---|---|---|
   | Listing | `ShTable` | a hand-built table + pagination |
   | Create/edit form | `ShForm` / `ShDialogForm` | `<form>` + manual axios |
   | Modal / slide-over | `ShDialog` / `ShDrawer` | a custom `fixed inset-0` div |
   | Overlay that's linkable, survives refresh, closes on Back or stacks | URL popup (`ShPopups`) | a dialog plus manual query syncing |
   | One-click request | `ShConfirmAction` / `ShSilentAction` | `window.confirm` + axios |

   `pages/(admin)/departments/index.vue` still hand-rolls its create modal + form.
   It is **legacy, not the pattern to copy.**

3. **Permissions on every Stream method** via `#[Permission('module.action')]`; gate
   the UI with `v-if-user-can` / `useUserStore().isAllowedTo(slug)` and give the
   menu item a `permission`.

4. **Validate** with `#[Validate([...])]` or `Validator::validate(request()->all(), …)`
   so `422` errors are field-keyed and `ShForm` shows them under each input.

5. **Listings return `->tableResponse([...searchable columns])`**, the paginator
   `ShTable` expects. Never invent a list envelope.

6. **User-facing copy** goes through `Notifier::send($slug, $notifiable, [...])` +
   `config/notifications.php`, never hard-coded in the caller.
   Admins override text and channels at **Settings › Core › Notification messages**
   (permission module `settings`, slugs `settings.notification_messages.*`). The email
   body is rich text: `App\Support\MailHtml` sanitizes it on save and `Notifier`
   escapes placeholder values; plain-text defaults keep working.

7. Record meaningful actions with `ShRepository::storeLog($slug, $message, $model)`.

8. **Pages never import a layout, and never use raw palette colours.**
   - `App.vue` picks the layout: `meta.guest` → `GuestLayout`; signed in → `AdminLayout`
     for `admin` / `super_admin`, `ClientLayout` for everyone else. Mark admin-only
     routes `meta.admin: true` (the router sends others home). A page's own last
     breadcrumb: `useBreadcrumbLabel(() => record.value?.name)` from `lib/pageMeta`.
   - Style with the design tokens so brand colours and dark mode just work:
     `bg-canvas` `bg-surface` `bg-muted` `border-line` `text-fg` `text-fg-muted`
     `text-fg-subtle` `bg-primary text-on-primary` `bg-primary-soft text-primary-strong`
     (+ `secondary`). Status colours use alpha fills with a dark variant
     (`bg-red-500/10 text-red-700 dark:text-red-300`). Never `bg-white`, `text-slate-*`,
     hex values or a hard-coded app name (`appName` from `lib/app`).
   - **Pages are the routes.** Every `.vue` file under `resources/js/pages/` is a route;
     there is no route list to edit (`shPages()` in `vite.config.js`, docs in
     `node_modules/@iankibetsh/sh-tailwind/documentation/routing.md`):
     `departments/index.vue` → `/departments`, `departments/[id].vue` →
     `/departments/:id`, `notifications/all.vue` → `/notifications/all`. `index.vue`
     is lowercase, `[name].vue` is a route param, any other file is its URL segment in
     kebab-case. Route names are the URL with dashes (`departments-id`).
   - **Group folders set who may see a page** and add nothing to the URL:
     `pages/(admin)/…` → `meta.admin` (admin roles only, others are sent home),
     `pages/(guest)/…` → signed-out pages, anything else → any signed-in user.
   - **Meta is derived**: `auth`, a `title` from the URL (`/activity-logs` → "Activity
     logs") and `breadcrumbs` from the folders above. Override in the page with
     `definePage({ title: 'Department permissions' })` (no import; a key replaces
     the default; imports work inside it, component variables don't). Keys that are
     not route options are meta, so `{ title }` equals `{ meta: { title } }`.
     `description` shows under the breadcrumbs; a crumb is `{ label, to }` (`href`
     also works), and listing the page itself last is fine.
   - A tabbed page is a wrapper file plus a `tab/` folder: `settings/core.vue` renders
     `<ShTabs base-url="/settings/core" />`, its tabs live in
     `settings/core/tab/<key>/index.vue` (+ `[slug].vue`).
   - Code only one feature uses lives in its folder: components (and popups such as
     `activity-logs/components/ActivityLogDetails.vue`) in `components/`, which is never a
     route, helpers as `*.js`. Shared code lives in `resources/js/components`, `lib`,
     `composables`. Import shared code as `@/…` (alias for `resources/js`),
     same-feature code relatively; one page never imports from another feature's folder.
   - New admin screen: its page file(s) under `pages/(admin)/<feature>/` + an item in
     the right group of `navigation/menu.js` (items nest up to 3 levels via
     `children`; a parent has no `path`). `router.js` only holds the guard and the
     few routes that are not pages (root redirect, catch-all).

## Backend: writing a Stream

```php
namespace App\Streams\Admin;

#[Permission('widgets')]                       // class gate — applies to every method
class WidgetsStream extends Stream
{
    public ?Widget $widget = null;             // public props → the client's `props`

    public function __construct(?int $id = null)
    {
        if ($id) $this->widget = Widget::findOrFail($id);
    }

    #[Permission('widgets.list')]
    public function list(): Response
    {
        return Widget::query()
            ->select(['id', 'name', 'status', 'created_at'])
            ->tableResponse(['name', 'status']);          // ShTable contract
    }

    #[Permission('widgets.update')]
    public function update(?int $id = null): array
    {
        $id ??= request()->integer('id');                 // hidden id from ShForm / row action
        $widget = Widget::findOrFail($id);
        $widget->update(Validator::validate(request()->all(), [
            'name'   => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(['draft', 'live'])],
        ]));
        ShRepository::storeLog('widget_updated', "Updated widget {$widget->name}", $widget);

        return ['status' => 'success', 'widget' => $widget->fresh()];
    }
}
```

- `params` are passed **positionally** (`update(?int $id)` gets `params[0]`); an object
  arg is also merged into the request body, so `request()->all()` / `Validator` see it.
- Keep Streams thin; reusable logic lives in `app/Services`.
- To make a feature grantable, add a permission-module JSON in
  `storage/app/private/permissions/modules/` matching its `module` slug.
- Full guide: `.claude/skills/sh-streamline-backend/SKILL.md`.

## Frontend

**API reference.** Component props and options are documented in the installed
packages, matching the installed version exactly:
`node_modules/@iankibetsh/sh-tailwind/llms.txt` (index of its `documentation/`) and
`node_modules/@iankibetsh/sh-core/README.md`. Read them instead of guessing a prop.
They win over the skills on API details; fix the skill if they disagree. Without
`node_modules`: `https://github.com/iankibet/sh-tailwind/blob/v<version>/documentation/`.

**This repo's conventions** are in the skills. Read the matching one before
building a screen:

| Task | Skill (`.claude/skills/…`) |
|---|---|
| Load data, call an action, build an endpoint; "which component?" | `sh-frontend-data/SKILL.md` (+ `wire-contracts.md`) |
| Create/edit form; which record the server updates | `sh-tailwind-forms/SKILL.md` (+ `examples.md`) |
| Listing; scoping vs filters; row actions + their backend | `sh-tailwind-tables/SKILL.md` (+ `examples.md`) |
| Modal / drawer | `sh-tailwind-dialogs/SKILL.md` |
| Record details / edit in a URL popup | `sh-tailwind-popups/SKILL.md` |
| Delete / approve / resend buttons | `sh-tailwind-actions/SKILL.md` |

**Gotchas that bite everywhere:**

- `getActionUrl(method, ...ids)` from `useStreamline` builds `ShForm :action` /
  `ShTable :endpoint`; the extra args become the method's positional params. That's
  how you scope to a parent record. Constructor args from `useStreamline(stream, id)`
  only feed the initial `props` fetch and are **not** forwarded to method calls.
- `await service.m()` resolves to the response body; `await shApis.doPost()` to the
  full axios response (`const { data } = …`).
- Don't catch and toast `422`s from `ShForm`; it renders them.
- `useStreamline`'s `loading` is true during **every** `service.*()` call, not just the
  first load. Gate a full-page spinner on missing data (`v-if="!record"`), never on
  `loading`, or saving swaps the page out and the user loses scroll and focus.

## Setup (already wired — don't duplicate)

`resources/js/app.js` registers `ShTailwind` (`baseApiUrl: '/api/'`,
`authMode: 'bearer'`, `streamlineUrl: 'streamline'`, table cache on, the
`tokenTheme` preset + small theme tweaks, the `popups` registry). sh-core is
installed by the same plugin; don't re-init it. `App.vue` picks the layout and
mounts `<ShPopups />`; `router.js` loads the user and enforces `meta.admin`; routes come from the page files.

Brand colours: `THEME_PRIMARY` / `THEME_SECONDARY` in `.env` (`config/theme.php`),
injected as CSS variables by `app.blade.php`; every shade and dark mode derives
from them. App name: `APP_NAME` (blade meta → `appName`). Dark mode:
`useColorMode()` from sh-tailwind (toggle in the header and user menu).

## Checklists

**New backend action**
- [ ] Public method on a `*Stream` class (or a route + controller for a webhook /
      download / redirect ceremony, with the reason noted)
- [ ] `#[Permission('module.action')]` on the method (and class where it fits)
- [ ] `Validator::validate` / `#[Validate]`, field-keyed errors
- [ ] Listing → `->tableResponse([...])`; mutation → `['status' => 'success', …]`
- [ ] `ShRepository::storeLog(...)` for anything auditable
- [ ] User-facing message → `Notifier::send(...)`, defined in `config/notifications.php`
- [ ] Permission-module JSON exists so it shows in the permission tree
- [ ] Feature test in `tests/Feature` hitting the stream; `./vendor/bin/pint`

**New frontend screen**
- [ ] Page file in the right group folder (`(admin)/` for admin screens); `definePage` only if the derived title/breadcrumbs are wrong; menu item
- [ ] No layout import; colours via tokens only (golden rule 8), checked in dark mode
- [ ] Components from golden rule 2; nothing hand-rolled
- [ ] Data via `useStreamline` / `shApis`; endpoints as `folder/class:method`
- [ ] UI gated with `v-if-user-can` / `isAllowedTo`; menu item has `permission`
