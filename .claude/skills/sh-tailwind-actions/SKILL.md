---
name: sh-tailwind-actions
description: >-
  Buttons that fire a single backend request in the Vue SPA — delete, suspend,
  approve, resend, retry, flush cache, mark-as-read. Covers ShConfirmAction (swal
  confirm → POST → toast) and ShSilentAction (request → toast, no prompt), plus the
  equivalent ShTable row-action keys. Do NOT use window.confirm + shApis/axios, and
  do NOT reach for a full ShForm when there are no fields to collect.
---

# ShConfirmAction & ShSilentAction

Import from `@iankibetsh/sh-tailwind`. Each renders one clickable element that runs a
request, shows a spinner while in flight, and toasts the result.

**Full API** (props with defaults, events) is in the installed package:
`node_modules/@iankibetsh/sh-tailwind/documentation/actions.md`.

| Component | Flow | Use for |
|---|---|---|
| `ShConfirmAction` | swal confirm dialog → POST → success/fail toast | destructive or significant one-click actions (delete, suspend, cancel) |
| `ShSilentAction` | request → toast (no prompt) | low-risk actions (resend email, retry job, refresh, mark read) |

## Rule

Do **not** write `if (window.confirm(...)) await shApis.doPost(...)`. Do **not** build
a `ShForm` / `<form>` for an action that collects no input. Use these two components
(or, inside a table, the equivalent action keys — see below).

## ShConfirmAction

```vue
<ShConfirmAction
  url="admin/widgets:destroy"
  :data="{ id: widget.id }"
  title="Delete widget?"
  message="This permanently removes the widget and its history."
  success-message="Widget deleted"
  fail-message="Could not delete the widget"
  btn-class="inline-flex items-center gap-2 rounded-xl bg-red-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-700"
  @success="() => router.push('/widgets')"
>
  <Trash2 :size="16" /> Delete widget
</ShConfirmAction>
```

`url` is a Streamline action string; identifying data goes in `:data`. Return a
`message` from the Stream method and it's toasted in place of `success-message`.

## ShSilentAction

```vue
<ShSilentAction
  url="admin/notifications:resend"
  :data="{ id: row.id }"
  method="POST"
  success-message="Notification resent"
  btn-class="text-sm font-semibold text-primary-strong hover:text-primary-strong"
  @success="reload++"
>
  Resend
</ShSilentAction>
```

No `title` / `message`; adds `method` (default `POST`) and `disable-success-message`.

## Backend side (`sh-streamline-backend`)

```php
#[Permission('widgets.delete')]
public function destroy(?int $id = null): array
{
    $id ??= request()->integer('id');           // ShConfirmAction sent { id } in `data`
    $widget = Widget::findOrFail($id);
    $widget->delete();
    ShRepository::storeLog('widget_deleted', "Deleted widget {$widget->name}");

    return ['status' => 'success', 'message' => 'Widget deleted'];
}
```

## Inside ShTable — use the row-action keys, not the components

A row action with `url` **is** these components:

```js
const actions = [
  // = ShConfirmAction
  { label: 'Suspend', url: 'admin/widgets:suspend', confirm: 'Suspend this widget?',
    permission: 'widgets.update' },
  { label: 'Delete', class: 'text-red-600', url: 'admin/widgets:destroy',
    confirm: 'Delete permanently?', permission: 'widgets.delete' },

  // = ShSilentAction
  { label: 'Resync', url: 'admin/widgets:resync' },
];
```

`{id}` in the `url` is filled from the row; the table reloads automatically after.
Only drop `ShConfirmAction`/`ShSilentAction` into a `#actions` slot when you need
custom markup, icons, or an `@success` that does more than reload (see
`sh-tailwind-tables` examples.md #4).

## Confirm-wrapped stream calls (no button component)

When the action is triggered from code, not a dedicated button:

```js
const { service } = useStreamline('admin/widgets');
await service.confirm('Archive all drafts older than 90 days?').archiveStaleDrafts();
```

Resolves only if the user confirms and the server returns success.

## Checklist

- [ ] `ShConfirmAction` (needs a prompt) or `ShSilentAction` (doesn't) — never `window.confirm` + axios
- [ ] `url` is a Streamline action string; identifying data goes in `:data`
- [ ] Destructive → `ShConfirmAction` + a red `btn-class` + `permission` gate (`v-if-user-can`)
- [ ] `@success` reloads the affected `ShTable` (`:reload++`) or refetches props
- [ ] Inside a table, prefer the `url` + `confirm` action keys over embedding the component
