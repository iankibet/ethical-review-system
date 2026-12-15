---
name: sh-tailwind-forms
description: >-
  Build create/edit forms in the Vue SPA with ShForm and ShDialogForm. Use for
  ANY form that writes to the backend — profile edit, create-resource, settings,
  multi-step signup, password change. Schema-driven: you pass a fields array, the
  component renders inputs, applies masks, submits to a Streamline action, and maps
  Laravel 422 errors under each field. Do NOT hand-build <form> + shApis/axios.
  Covers this repo's patterns (which record, dialogs, backend pairing);
  examples.md has complete views.
---

# ShForm & ShDialogForm

Import from `@iankibetsh/sh-tailwind`. Both submit to a **Streamline action string**
(`"folder/class:method"`), toast on success, and render `422` errors inline.

**Full API** (field schema, type inference, option shapes, masks, inputs, file
uploads, custom inputs, `preSubmit`, props/events) is in the installed package:
`node_modules/@iankibetsh/sh-tailwind/documentation/forms.md` and `inputs.md`.
This skill covers how forms are used *in this repo*.

## When to use which

| Situation | Component |
|---|---|
| Form is the main content of a page / card / section | `ShForm` |
| "Edit" / "Add" button that opens a modal with the form | `ShDialogForm` |
| Form inside your own `ShDialog`, or a URL popup | `ShForm` (it closes its host on success) |

## Rule

Never write `<form @submit.prevent>` + `shApis.doPost` + manual error refs for a
standard create/edit. `pages/(admin)/departments/index.vue` hand-rolls its create
form — it is **legacy**, not the pattern.

## Create form + the Stream method it pairs with

```vue
<ShForm
  action="admin/departments:create"
  :fields="[
    { name: 'name', label: 'Department name', placeholder: 'e.g. Editorial', required: true },
    { name: 'description', type: 'textarea', rows: 4 },
  ]"
  submit-label="Create department"
  success-message="Department created"
  @success="emit('created')"
/>
```

```php
#[Permission('departments.create')]
public function create(): array
{
    $data = Validator::validate(request()->all(), [
        'name'        => ['required', 'string', 'max:255', Rule::unique('departments', 'name')],
        'description' => ['nullable', 'string'],
    ]);
    $department = Department::create($data);
    return ['status' => 'success', 'department' => $department];
}
```

Name fields after their columns: `email`, `phone`, `description`, `*_at` and friends
infer their input type, so most fields are just a string.

## Edit in a dialog (real pattern from `pages/(admin)/admins/[id].vue`)

```vue
<script setup>
const { getActionUrl, props } = useStreamline('admin/admins', Number(route.params.id));
const admin = computed(() => props.user);
const detailFields = computed(() => [          // computed when options come from props
  { name: 'name', label: 'Full name', required: true },
  { name: 'phone', type: 'phone', countryCode: 'KE', required: true },
  { name: 'department_id', label: 'Department', options: props.departments ?? [] },  // [{ id, name }] ok
]);
</script>

<template>
  <ShDialogForm title="Edit administrator" :action="getActionUrl('saveDetails')"
                :fields="detailFields" :current-data="admin" submit-label="Save changes"
                success-message="Administrator updated" @success="(res) => (props.user = res.user)">
    <template #trigger><Pencil :size="17" /> Edit details</template>
  </ShDialogForm>
</template>
```

### How the server knows *which* record

- **Hidden `id` from `:current-data`** (default): the method reads
  `request()->integer('id')`. Send nothing with `:hidden-id="false"` (e.g. `auth/user`
  self-service), or *only* the id with `:current-data="{ id: admin.id }"`.
- **Id in the endpoint**: `:action="getActionUrl('adjust', walletId)"` → the method's
  `params[0]`. Use it for scoped sub-actions with no natural `id` field.
- Constructor args from `useStreamline(..., id)` are **not** forwarded to the method.
  A plain `'admin/admins:saveDetails'` equals `getActionUrl('saveDetails')`;
  `getActionUrl` only matters when you append params. See `sh-frontend-data`.

### Opening it from a parent (e.g. a table row)

`v-model:open` hides the built-in trigger and gives you control:

```vue
<ShDialogForm v-if="editing" :key="editing.id" v-model:open="dialogOpen"
              :action="getActionUrl('update')" :fields="fields" :current-data="editing"
              @success="editing = null" />
```

If the edit should be linkable / survive refresh, make it a URL popup instead
(`sh-tailwind-popups`).

## Validation — hands off

On `422`, `ShForm` shows the first message under each field, clears it on focus, and
in a wizard jumps to the failing step. **Do not** add an `@error` handler for
validation: `@error` only fires for non-422 failures, which `ShForm` already toasts.
The backend must return field-keyed errors; `Validator::validate()` / `#[Validate]`
do this automatically.

## Checklist

- [ ] `ShForm` or `ShDialogForm` — not a hand-rolled `<form>`
- [ ] `action` is a Streamline string (or `getActionUrl('method', id)` for a scoped sub-action)
- [ ] Edit flows pass `:current-data`; the method reads the id the way the form sends it
- [ ] Backend returns field-keyed `422`; no client-side validation-error handling
- [ ] `success-message` set; `@success` refreshes the parent (table `:reload++` / props)
- [ ] Server-sourced options use `options: { url: 'endpoint' }` or a `props` computed
