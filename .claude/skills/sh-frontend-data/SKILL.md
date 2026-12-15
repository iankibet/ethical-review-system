---
name: sh-frontend-data
description: >-
  How the Vue SPA talks to the Laravel backend in this repo. Use whenever a
  component needs to load data, call a server action, or resolve an endpoint URL
  for a form/table. Covers useStreamline (bound service + reactive props),
  shApis (one-off calls), getActionUrl, endpoint string format, confirm wrapper,
  error handling, and which sh-tailwind component to reach for. Start here, then
  see sh-tailwind-forms / sh-tailwind-tables / sh-tailwind-dialogs / sh-tailwind-actions.
---

# Frontend data access (sh-core + Streamline)

Every backend call is a **Streamline action** addressed as `"folder/class:method"`
— e.g. `admin/admins:list`, `auth/user:updateProfile`. It resolves to
`App\Streams\<Folder>\<Class>Stream::method()`. There is no REST URL to build.

The plugin is already installed in `resources/js/app.js` (`baseApiUrl: '/api/'`,
`streamlineUrl: 'streamline'`, bearer auth). Do not re-init sh-core.

Exact props/options for every component are in the installed package's own docs:
`node_modules/@iankibetsh/sh-tailwind/llms.txt` indexes them (version-matched; they
win over any skill on API details).

Low-level HTTP details — stream→class resolution order, the exact ShTable
request/response JSON, options-url shape, sort-param rules — live in
[`wire-contracts.md`](./wire-contracts.md) in this folder.

## Decision table — what to use

| You need to… | Use | Skill |
|---|---|---|
| Show a paginated list of records | `ShTable` | `sh-tailwind-tables` |
| Create or edit one record | `ShForm` / `ShDialogForm` | `sh-tailwind-forms` |
| Show a modal / slide-over of custom content | `ShDialog` / `ShDrawer` | `sh-tailwind-dialogs` |
| Overlay that lives in the URL (refresh, link, Back, stacking) | `ShPopups` / `ShPopupLink` | `sh-tailwind-popups` |
| One button that POSTs (delete, approve, resend) | `ShConfirmAction` / `ShSilentAction` | `sh-tailwind-actions` |
| Load initial page data + call actions on a stream | `useStreamline()` | this skill |
| A single ad-hoc read/write outside a component pattern | `shApis.doPost()` | this skill |

Prefer the components. Only drop to `useStreamline` / `shApis` for page-level data
loading, custom widgets, or flows no component covers.

## `useStreamline(stream, ...constructorArgs)`

Binds to one stream. Returns `{ service, props, loading, getActionUrl, confirmAction }`.

```js
import { useStreamline } from '@iankibetsh/sh-core';
import { computed } from 'vue';
import { useRoute } from 'vue-router';

const route = useRoute();
// constructor args map to the Stream's __construct(...) positionally
const { service, props, loading, getActionUrl } = useStreamline('admin/admins', Number(route.params.id));

// props = the Stream's public properties, fetched via an implicit onMounted() call.
// Access is lazy + reactive — read them in computed():
const admin = computed(() => props.user);
const departments = computed(() => props.departments ?? []);

// call an action: service.<method>(...positionalParams)
async function save(payload) {
  const data = await service.update(admin.value.id, payload); // admin/admins:update
  props.user = data.user;                                     // props are writable locally
}

// force a re-fetch of props
await service.reload();   // alias: service.refresh()
```

Key facts:
- **Params are positional.** `service.update(5, { name })` → PHP `update(?int $id = null)`
  gets `5` as `params[0]`; the object is *also* merged into the request body, so
  `Validator::validate(request()->all(), …)` sees `name`.
- `props` starts empty and populates after the implicit `onMounted` round-trip;
  always read through `computed()` and guard with `v-if="!loading && admin"`.
- With table caching on, `props` hydrate from IndexedDB first, then revalidate.

### `getActionUrl(method, ...params)` — build an endpoint string for a component

`ShForm` / `ShDialogForm` (`action` prop) and `ShTable` (`endpoint` prop) all take a
**string**. `getActionUrl` builds it, and **the extra args become the method's
positional parameters** (`params[0]`, `params[1]`, …) — this is how you scope a
component to a parent record.

```js
const { getActionUrl } = useStreamline('admin/wallets', walletId);

getActionUrl('saveDetails')
// → "streamline?action=saveDetails&stream=admin/wallets"

getActionUrl('adjust', walletId)
// → "streamline?action=adjust&stream=admin/wallets&params[0]=<walletId>"
//   backend: public function adjust(int $walletId) { ... }   ← gets walletId

getActionUrl('transactions', walletId)
// same shape; feed straight into <ShTable :endpoint="...">
```

Rules that trip people up:
- **Constructor args are NOT auto-forwarded.** `useStreamline('admin/wallets', walletId)`
  passes `walletId` to the *stream constructor* for the implicit `onMounted` props
  fetch only. A `getActionUrl('adjust')` or `service.adjust()` call runs the *method*
  with an empty param list — you must pass the id again: `getActionUrl('adjust', walletId)`.
- A method invoked this way runs with its **constructor at defaults** (ShTable/ShForm
  don't send `initialParams`). So a scoped method must take the id as a real
  parameter — do **not** rely on `$this->wallet` set in the constructor.
- Keep `streamlineUrl` **relative** (this template: `streamlineUrl: 'streamline'` in
  `app.js`). `getActionUrl` output is only safe to hand to `shApis` / `ShTable` /
  `ShForm` when it's relative; an absolute value double-resolves and breaks.

```vue
<!-- form scoped to a wallet -->
<ShForm :action="getActionUrl('adjust', walletId)"
        :fields="[{ name: 'amount', mask: 'money', required: true }, { name: 'reason', type: 'textarea' }]"
        submit-label="Adjust balance" success-message="Balance adjusted" @success="reloadTx++" />

<!-- table scoped to the same wallet -->
<ShTable :endpoint="getActionUrl('transactions', walletId)"
         :columns="txColumns" :reload="reloadTx" sort-by="created_at" sort-method="desc" />
```

```php
#[Permission('wallets')]
class WalletsStream extends Stream
{
    public ?Wallet $wallet = null;

    public function __construct(?int $walletId = null)   // used for onMounted props only
    {
        if ($walletId) $this->wallet = Wallet::findOrFail($walletId);
    }

    #[Permission('wallets.transactions')]
    public function transactions(int $walletId): Response   // ShTable passes params[0]
    {
        return WalletTransaction::query()
            ->where('wallet_id', $walletId)
            ->select(['id', 'type', 'amount', 'balance_after', 'reason', 'created_at'])
            ->tableResponse(['type', 'reason']);           // pagination/search keys ride the same GET
    }

    #[Permission('wallets.adjust')]
    public function adjust(int $walletId): array            // ShForm passes params[0] + body fields
    {
        $data = Validator::validate(request()->all(), [
            'amount' => ['required', 'numeric', 'not_in:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $wallet = Wallet::findOrFail($walletId);
        $tx = $wallet->adjustBy($data['amount'], $data['reason']);
        ShRepository::storeLog('wallet_adjusted', "Adjusted {$wallet->ref} by {$data['amount']}", $wallet);

        return ['status' => 'success', 'transaction' => $tx];
    }
}
```

For a stream with no scoping at all, just pass the plain string:
`<ShForm action="admin/departments:create" … />`, `<ShTable endpoint="admin/users:list" … />`.

### Passing the id a second way — `data` / hidden `id`

When a component already sends a body (a row action's `data`, or `ShForm`'s hidden
`id` from `:current-data`), the backend can read it positionally *or* by name:

```js
{ label: 'Reverse', url: 'admin/wallets:reverseTx', data: { id: row.id }, confirm: 'Reverse?' }
```
```php
public function reverseTx(?int $id = null): array
{
    $id ??= request()->integer('id');   // param resolution also matches a body key named like the arg
    // ...
}
```

Use `getActionUrl(method, id)` for the **table/form endpoint itself**; use `data` /
hidden `id` for **per-row** identifiers inside an action.

## `shApis` — one-off calls

```js
import { shApis } from '@iankibetsh/sh-core';

const { data } = await shApis.doPost('auth/notifications:read', { params: [id] });
await shApis.doPost('admin/widgets:create', { name, status });   // body merged into request
// doGet / doPut / doPatch / doDelete exist with the classic signatures
```

Used in this repo by `resources/js/stores/notifications.js` and `GoogleAuth.vue`.

### Return shapes — read this before you `await`

The two APIs unwrap the response to **different depths**. Getting this wrong gives
you a blank page with HTTP 200 and no console error.

| Call | Resolves to | Read the payload as |
|---|---|---|
| `await service.update(id, body)` (bound `useStreamline` service) | the **response body** | `const data = await service.update(...)`  → `data.widget` |
| `await shApis.doPost('x:m', body)` | the **full axios response** | `const { data } = await shApis.doPost(...)`  → `data.widget` |
| `await service.confirm(msg).m(...)` | the swal payload's `response` (or `undefined` if the user dismisses) | `const res = await service.confirm(...).m(...)` |

So: `shApis.*` always needs one extra `.data` hop that the bound service already did
for you. In dev, `ShTable` warns when a list endpoint returns 200 but no paginator.

## Confirm-wrapped stream calls

```js
const { service } = useStreamline('admin/widgets');
// shows a swal confirm; resolves only if the user confirms AND the server returns success
await service.confirm('Delete this widget permanently?').destroy(row.id);
```

## Error handling

- **Validation (`422`)**: let `ShForm` render them under fields — do **not** catch/toast.
  For manual calls, `reason.response.data.errors` is `{ field: [messages] }`.
- **Everything else**: `shRepo.showToast(reason.response?.data?.message ?? 'Failed', 'error')`.

```js
import { shRepo } from '@iankibetsh/sh-core';
try {
  await service.list();
} catch (reason) {
  shRepo.showToast(reason.response?.data?.message ?? 'Unable to load', 'error');
}
```

## Permission gating (client side)

```js
import { useUserStore } from '@iankibetsh/sh-core';
const userStore = useUserStore();
userStore.isAllowedTo('widgets.update');   // boolean
```

```vue
<button v-if-user-can="'widgets.create'">Add widget</button>
```

`ShTable` actions/columns and `ShTabs` tabs accept a `permission` key and self-hide.
Every `resources/js/navigation/menu.js` item carries a `permission` slug.
