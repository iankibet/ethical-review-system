---
name: sh-tailwind-tables
description: >-
  Build record listings in the Vue SPA with ShTable. Use for ANY page that shows a
  searchable/sortable/paginated list of backend records — users, orders, logs,
  anything. ShTable is server-driven (pairs with ->tableResponse() on the Stream),
  has an offline IndexedDB cache, row + bulk actions, custom cells, and dot-path
  columns. Do NOT hand-build <table> + pagination + search state. Covers this
  repo's patterns (scoping, filters, row actions + backend, cache policy);
  examples.md has complete views incl. the backend.
---

# ShTable

Import from `@iankibetsh/sh-tailwind`. `endpoint` points at a Streamline list action;
the component owns search, sort, pagination, per-page, date range, the offline cache,
and desktop-table / mobile-card rendering.

**Full API** (every prop, column and action key, slots, events, the request
contract, cache internals) is in the installed package:
`node_modules/@iankibetsh/sh-tailwind/documentation/table.md`. This skill covers how
tables are used *in this repo*.

## Rule

Never hand-build a `<table>`, a pagination bar, or debounced search state for
backend data. `ShTable` + a `->tableResponse([...])` method is the whole stack.

## Real example — `pages/(admin)/activity-logs/index.vue`

```vue
<ShTable
  endpoint="admin/activity-logs:list"
  :columns="columns"
  :actions="[{ label: 'Details', handler: openDetails }]"
  sort-by="logs.created_at" sort-method="desc"
  :cache="false"
  @row-click="openDetails"
>
  <!-- openDetails = (row) => popups.open('ActivityLogDetails', { type: 'drawer',
       title: eventLabel(row.slug), props: { id: row.id } }) — a computed title, so
       a handler instead of the `popup:` key, whose title only fills {placeholders} -->
  <template #cell-created_at="{ value }">…date + time…</template>
  <template #cell-ip_address="{ row, value }"><CountryFlag :code="row.country_code" /> {{ value }}</template>
</ShTable>
```

```php
#[Permission('activity_logs.list')]
public function list(): Response
{
    return Log::query()
        ->leftJoin('users', 'users.id', '=', 'logs.user_id')
        ->select(['logs.id', 'logs.slug', 'logs.log', 'logs.ip_address', 'logs.country_code',
                  'logs.created_at', 'users.name as user'])
        ->tableResponse(['logs.slug', 'logs.log', 'logs.ip_address', 'users.name']);  // searchable
}
```

`->tableResponse($searchable)` returns the paginator `ShTable` expects and applies
search, sort and pagination. With joins, `sort-by` and the searchable columns must
be table-qualified (`logs.created_at`).

## Scoping vs filtering — pick by what the argument *is*

- **Scope** (required; *which* parent the list belongs to — a wallet's transactions):
  bake it into the endpoint with `getActionUrl`. It arrives as a positional param.

  ```js
  const { getActionUrl } = useStreamline('admin/wallets', walletId);
  ```
  ```vue
  <ShTable :endpoint="getActionUrl('transactions', walletId)" :columns="txColumns" :reload="reloadTx" />
  ```
  ```php
  #[Permission('wallets.transactions')]
  public function transactions(int $walletId): Response
  {
      return WalletTransaction::query()->where('wallet_id', $walletId)
          ->select(['id', 'type', 'amount', 'reason', 'created_at'])
          ->tableResponse(['type', 'reason']);
  }
  ```

  **Do not** scope via a constructor property (`$this->wallet`): `ShTable` calls the
  method directly and the constructor runs with defaults.

- **Filter** (optional; *which rows match* — status, a toggle): `:params="{ status }"`.
  Read it with `request()->input('status')` in the list method. Changing it reloads
  from page 1.

## Row actions in this repo

Use the action keys, not `handler` + manual axios. A `url` action POSTs
`{ ...data, id: row.id }` automatically, so the method reads the id itself:

```js
const actions = [
  { label: 'Details', popup: { comp: 'ViewWidget', type: 'drawer', title: '{name}' } },  // URL popup
  { label: 'Edit', handler: (row) => (editing.value = { ...row }) },                    // opens a ShDialogForm
  { label: 'Delete', url: 'admin/widgets:destroy', confirm: 'Delete this widget?',
    class: 'text-red-600', permission: 'widgets.delete' },
];
```
```php
#[Permission('widgets.delete')]
public function destroy(?int $id = null): array
{
    $id ??= request()->integer('id');
    Widget::query()->findOrFail($id)->delete();
    return ['status' => 'success', 'message' => 'Widget deleted'];   // toasted by the table
}
```

`url` / `confirm` actions and `popup` (after a form success) reload the table
themselves. **Bulk actions don't**: they call your `handler(rows)` and clear the
selection, so reload yourself when the handler's request finishes. After any other
external change (a form elsewhere on the page) bump `:reload`.

## Clickable rows must look clickable

`row-link` alone only changes the cursor. When rows open a record, also render the
name as a real `RouterLink` (keyboard, middle-click, new tab) and a trailing link
saying what opens. `pages/(admin)/admins/index.vue` / `pages/(admin)/departments/index.vue`:

```vue
<ShTable endpoint="admin/admins:list" :columns="columns" row-link="/admins/{id}">
  <template #cell-name="{ row }">
    <RouterLink :to="`/admins/${row.id}`" class="group/name flex items-center gap-3" @click.stop>…avatar + name…</RouterLink>
  </template>
  <template #actions="{ row }">
    <RouterLink :to="`/admins/${row.id}`" class="… text-primary-strong" @click.stop>View <ChevronRight :size="16" /></RouterLink>
  </template>
</ShTable>
```

(`@click.stop` stops the row's own navigation firing too; `app.js` gives clickable
rows a brand-tinted hover.)

## Cache policy

`app.js` enables the offline cache app-wide. Pass `:cache="false"` for
**permission-sensitive or fast-changing** lists (admins, activity logs and
departments all do). Keep it on for large, mostly-static directories (users).

## Checklist

- [ ] `ShTable` with `endpoint`, not a hand-built table
- [ ] Backend `list()` returns `->tableResponse([...searchable columns])`
- [ ] `sort-by` matches a real (often table-qualified) column
- [ ] Scope via `getActionUrl(method, id)`; filters via `:params`
- [ ] Row mutations use `url` (+ `confirm`) actions; detail views use `popup`
- [ ] Destructive actions: `class: 'text-red-600'` + `confirm` + `permission`
- [ ] `:cache="false"` for permission-sensitive/volatile data
- [ ] After an external create/edit, bump `:reload`
