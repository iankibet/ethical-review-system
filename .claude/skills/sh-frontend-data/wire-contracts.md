# Wire contracts (Streamline HTTP layer)

Reference for the raw HTTP behind `useStreamline` / `shApis` / `ShTable` / `ShForm`.
You rarely touch this directly, but it explains 404s and empty tables.

## Stream slug → class resolution

Slug `admin/orders` (from `"admin/orders:someMethod"`):

1. Split on `/`, `Str::studly` each segment (`-`/`_` → spaces first, so
   `activity-logs` → `ActivityLogs`), join with `\`  → `Admin\Orders`.
2. Prepend `config('streamline.class_namespace')` (`App\Streams`), append
   `config('streamline.class_postfix')` (`Stream`) unless the path already ends in it.
   **Primary:** `App\Streams\Admin\OrdersStream`.
3. If that class does not exist, repeat the **last segment** as a sub-namespace:
   **Fallback:** `App\Streams\Admin\Orders\OrdersStream`.
4. Still nothing → `abort(404, 'Stream class not found')`.

Only those two candidates — no deeper search. The action name is also `Str::studly`-ed,
so `:saveDetails` and `:save-details` both hit `saveDetails()`.

The flat form (`POST /api/streamline/admin/orders/close/5`) walks path segments one at
a time, stops at the first that resolves to a class, and treats the remainder as
`action` + positional params.

> After you move or rename a Stream, run `composer dump-autoload` — a stale classmap
> makes every request 500.

## ShTable request

`GET streamline?...` with these keys (empty ones omitted):

| key | meaning |
|---|---|
| `order_by` | column name (a dot-path column `name` is sent verbatim, e.g. `products.created_at`) |
| `order_method` | `asc` \| `desc` |
| `per_page`, `page` | pagination |
| `filter_value` | search box text |
| `paginated` | always `true` |
| `from`, `to`, `period` | date-range filter (when the table uses one) |
| `exact` | exact-match filter value |

`order_by` / `order_method` are passed **straight to `->orderBy()`** with no
whitelist — qualified `table.column` works, but never build these from raw user
input on a stream that widens the column set.

## ShTable response — must be a Laravel paginator

`->tableResponse(['searchKey', ...])` returns:

```json
{ "status": "success",
  "data": { "data": [ ...rows ], "total": 42, "per_page": 10,
            "current_page": 1, "last_page": 5, "from": 1 } }
```

`ShTable` unwraps one optional envelope layer (`res.data.data ?? res.data`) and reads
`data / total / per_page / current_page / last_page / from`. A 200 that isn't this
shape renders an empty table (dev build warns).

## options-url (select / suggest fields)

A field `options: { url: 'admin/x:widgetOptions' }` expects:

```json
{ "data": [ { "value": 1, "label": "Sprocket" }, ... ] }
```

## Row `url` actions

`ShTable` POSTs `{ ...action.data, id: <row.id> }` by default. Opt out with
`sendRowId: false`; point at another column with `idKey: 'uuid'`; an explicit `id`
in `action.data` wins. `{token}` placeholders in the `url`/`link` string are filled
from the row by dot-path.
