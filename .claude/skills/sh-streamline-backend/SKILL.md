---
name: sh-streamline-backend
description: >-
  Write or change server-side actions in this Laravel app. Use whenever adding an
  endpoint, list, create/update/delete, or any backend behaviour. Covers Streamline
  Stream classes, #[Permission] gating, validation with field-keyed errors,
  ->tableResponse() for listings, activity logging and Notifier. The SPA's client
  actions always go through Streamline; routes/controllers only for webhooks, file
  downloads/uploads and redirect ceremonies.
---

# Streamline backend

The app's client<->server API surface is **Stream classes**. The client posts
`{ stream, action, params }` to `/api/streamline`; endpoints are written
`folder/class:method` and resolve to `App\Streams\<Folder>\<Class>Stream::method()`.

## Do / Don't

- **Do** add each action the SPA calls as a public method on a `*Stream` class in
  `app/Streams/`. Always use Streamline for these, not `routes/api.php` or controllers.
- **Do** still use a route + controller for traffic that isn't a Streamline client
  call: inbound webhooks / third-party callbacks (unauthenticated, signature-verified),
  file downloads / uploads / streamed responses, and browser redirect ceremonies
  (OAuth callbacks, WebAuthn -- see `app/Http/Controllers/PasskeyController.php`). Keep
  these in `routes/web.php` with a comment on why they can't be a Stream.
- **Do** keep Streams thin — put reusable, framework-agnostic logic in `app/Services/`.

## Anatomy

```php
namespace App\Streams\Admin;

use App\Models\Widget;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

#[Permission('widgets')]                         // class gate: every method
class WidgetsStream extends Stream
{
    public ?Widget $widget = null;              // public props → client `props` payload

    public function __construct(?int $id = null)
    {
        if ($id) $this->widget = Widget::findOrFail($id);
    }

    #[Permission('widgets.list')]
    public function list(): Response
    {
        return Widget::query()
            ->select(['id', 'name', 'status', 'created_at'])
            ->tableResponse(['name', 'status']);          // paginator shaped for ShTable
    }

    #[Permission('widgets.create')]
    public function create(): array
    {
        $data = Validator::validate(request()->all(), [
            'name'   => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(['draft', 'live'])],
        ]);
        $widget = Widget::create($data);
        ShRepository::storeLog('widget_created', "Created widget {$widget->name}", $widget);

        return ['status' => 'success', 'widget' => $widget];
    }

    #[Permission('widgets.update')]
    public function update(?int $id = null): array
    {
        $id ??= request()->integer('id');
        $widget = Widget::findOrFail($id);
        $data = Validator::validate(request()->all(), [
            'name'   => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(['draft', 'live'])],
        ]);
        $widget->update($data);

        return ['status' => 'success', 'widget' => $widget->fresh()];
    }

    #[Permission('widgets.delete')]
    public function destroy(int $id): array
    {
        Widget::findOrFail($id)->delete();
        return ['status' => 'success', 'message' => 'Widget deleted'];
    }
}
```

## Rules

| Concern | Convention |
|---|---|
| Routing | none for SPA actions -- method name is the action, `folder/class:method` from the client. Plain routes only for webhooks / downloads / redirect ceremonies |
| Params | positional: `update(?int $id)` gets `params[0]`, `params[1]`, … Trailing `null`s are trimmed. A body/query key whose name matches the parameter also resolves it. Everything not in `params` is in `request()->all()` — so object args + `Validator` work |
| Method vs constructor params | `params` fill the **method** args; `initialParams` (or `params` when the action *is* `onMounted`) fill the **constructor**. A direct action call (`service.x()`, `ShForm`/`ShTable` via `getActionUrl`) runs the constructor at **defaults** — so a scoped method (`transactions(int $walletId)`, `adjust(int $walletId)`) must take the id as a real parameter, not read `$this->wallet` |
| Permissions | `#[Permission('module.action')]` on the method, `#[Permission('module')]` on the class. Enforced via `Gate::before` → `$user->isAllowedTo()` |
| Validation | `#[Validate([...])]` attribute (auto-runs) **or** `Validator::validate(request()->all(), [...])`. Return **field-keyed** errors so `ShForm` shows them under each input |
| Listing response | `->tableResponse([...searchable columns])` — never a custom envelope |
| Mutation response | `['status' => 'success', ...]` (plain array) |
| Initial page data | set public props in the constructor / implicit `onMounted`; they serialize into client `props` |
| Audit | `ShRepository::storeLog($slug, $message, $model)` for anything meaningful |
| User-facing copy | `Notifier::send($slug, $notifiable, [$placeholders])`; define content in `config/notifications.php`, never inline |

## Making a feature grantable

Add a permission-module JSON under `storage/app/private/permissions/modules/` whose `module`
segment matches your `#[Permission('module.action')]` slugs, so it appears in the
Departments permission tree. Run `php artisan sh:init` once after install to seed defaults.

Permissions nest to any depth (multi-level / multi-stage); a nested slug is the dotted
path, e.g. `#[Permission('tasks.categories.special_categories.edit')]`. Optional
`label` / `description` keys (module or any node) show on the Departments screen;
otherwise labels come from the slug (`reversePayment` → "Reverse payment").

```json
{
    "main": "admin/tasks", "roles": ["admin"], "description": "Task board",
    "children": {
        "list": { "main": "list", "roles": ["admin"] },
        "categories": { "main": "categories", "roles": ["admin"], "children": {
            "special_categories": { "main": "special", "roles": ["admin"],
                "description": "Need extra sign-off",
                "children": {
                    "edit": { "main": "edit", "roles": ["admin"] },
                    "delete": { "main": "delete", "roles": ["admin"] }
                } }
        } }
    }
}
```

Granting a nested permission in the UI also grants its parents; revoking a parent
revokes everything under it.

## Gotchas

- **Moved or renamed a Stream?** Run `composer dump-autoload` — a stale classmap
  makes every request to it 500.
- Slug `admin/orders` resolves to `App\Streams\Admin\OrdersStream`, falling back to
  `App\Streams\Admin\Orders\OrdersStream` if the first doesn't exist. Full resolution
  rules: `sh-frontend-data/wire-contracts.md`.
- `admin/widgets` is a **demo** stream (model, migration, `widgets.json`, tests) that
  backs the sh-tailwind skill examples. Delete it (and drop `widgets` from the
  `sh:add-admin` grant test) when you start a real app.

## Before finishing

- Feature test in `tests/Feature/` that calls the stream (see existing `*StreamTest`).
- `./vendor/bin/pint` to format.
- `composer test`.
