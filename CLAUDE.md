# CLAUDE.md

**Read [AGENTS.md](AGENTS.md) first** — it is the canonical guide for working in this
repo (the sh stack: Laravel Streamline + sh-core + sh-tailwind).

Topic skills are available under `.claude/skills/` and are auto-selected by task.
They cover **this repo's conventions**; the forms and tables folders also carry
`examples.md` (complete views with their backend methods). For exact component
props/options read the installed package docs, indexed by
`node_modules/@iankibetsh/sh-tailwind/llms.txt`; they match the installed version.

| Skill | Use when |
|---|---|
| `sh-streamline-backend` | Any server action — Stream classes, `#[Permission]`, validation, `tableResponse`, `Notifier`, logging |
| `sh-frontend-data` | Component needs to load data / call an action — `useStreamline`, `shApis`, `getActionUrl`; the "which component" decision table |
| `sh-tailwind-forms` | Any create/edit form — `ShForm`, `ShDialogForm`, which record, backend pairing |
| `sh-tailwind-tables` | Any record listing — `ShTable` scoping vs filters, row actions + backend, cache policy |
| `sh-tailwind-dialogs` | Modals / slide-overs — `ShDialog`, `ShDrawer`, `ShDialogBtn`, `ShDrawerBtn` |
| `sh-tailwind-popups` | Overlays in the URL (refresh, link, Back, stacking) — `ShPopups`, `ShPopupLink`, table `popup:` actions |
| `sh-tailwind-actions` | One-click request buttons — `ShConfirmAction`, `ShSilentAction`, table `url` actions |

## Non-negotiables (see AGENTS.md for detail)

1. The SPA's client↔server actions are `App\Streams\**\*Stream` methods — always use
   Streamline for these, not `routes/api.php` or resource controllers. Routes +
   controllers are still correct for non-Streamline traffic: inbound webhooks,
   file downloads/uploads, and redirect ceremonies (OAuth/WebAuthn — see
   `PasskeyController`). Note the reason when you add one.
2. Prefer sh-tailwind components over hand-rolled UI: `ShTable` not custom tables,
   `ShForm`/`ShDialogForm` not `<form>`+axios, `ShDialog`/`ShDrawer` not custom
   overlays, `ShConfirmAction`/`ShSilentAction` not `window.confirm`+axios.
   `pages/(admin)/departments/index.vue` still hand-rolls its create modal + form — legacy, not the model.
3. `#[Permission('module.action')]` on every Stream method; gate the UI to match.
4. Validate → field-keyed `422` errors for `ShForm`. Listings → `->tableResponse([...])`.
5. User-facing copy → `Notifier::send()` + `config/notifications.php`.

6. Frontend pages are the routes: `resources/js/pages/<feature>/index.vue`, `[id].vue`,
   under `(admin)/` or `(guest)/` group folders; no route list. See AGENTS.md golden rule 8.

Run `./vendor/bin/pint` and `composer test` before finishing backend work.
