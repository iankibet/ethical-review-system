# ShForm / ShDialogForm — complete examples

Copy-paste starting points. Each shows the Vue view **and** the Streamline method it
calls.

---

## 1. Create resource, inline form on a page

`resources/js/pages/(admin)/widgets/create.vue` (route `/widgets/create`)

```vue
<script setup>
import { ShForm } from '@iankibetsh/sh-tailwind';
import { useRouter } from 'vue-router';

const router = useRouter();

const fields = [
  { name: 'name', required: true },
  { name: 'status', type: 'select', required: true,
    options: [{ value: 'draft', label: 'Draft' }, { value: 'live', label: 'Live' }] },
  { name: 'price', mask: { type: 'money', prefix: 'KES ', decimals: 0 } },
  { name: 'description', type: 'textarea', rows: 5, helper: 'Shown on the public page.' },
];
</script>

<template>
  <div>
    <div class="mx-auto max-w-xl rounded-2xl border border-line bg-surface p-6 sm:p-8">
      <h1 class="text-xl font-semibold text-fg">New widget</h1>
      <ShForm
        class="mt-6"
        action="admin/widgets:create"
        :fields="fields"
        submit-label="Create widget"
        success-message="Widget created"
        @success="() => router.push('/widgets')"
      />
    </div>
  </div>
</template>
```

```php
// app/Streams/Admin/WidgetsStream.php
#[Permission('widgets.create')]
public function create(): array
{
    $data = Validator::validate(request()->all(), [
        'name'        => ['required', 'string', 'max:255'],
        'status'      => ['required', Rule::in(['draft', 'live'])],
        'price'       => ['nullable', 'numeric', 'min:0'],
        'description' => ['nullable', 'string'],
    ]);
    $widget = Widget::create($data);
    ShRepository::storeLog('widget_created', "Created widget {$widget->name}", $widget);

    return ['status' => 'success', 'widget' => $widget];
}
```

---

## 2. Edit from a table row — dialog form + table reload

`resources/js/pages/(admin)/widgets/index.vue` (route `/widgets`)

```vue
<script setup>
import { ShTable, ShDialog, ShForm } from '@iankibetsh/sh-tailwind';
import { ref } from 'vue';

const reload = ref(0);
const editing = ref(null);            // null = closed; a row object = open + prefill

const columns = [
  { name: 'name' },
  { name: 'status' },
  { name: 'price', format: 'money' },
  { name: 'created_at', label: 'Created', format: 'date' },
];
const actions = [
  { label: 'Edit', handler: (row) => (editing.value = { ...row }) },
];
const fields = [
  { name: 'name', required: true },
  { name: 'status', type: 'select', options: [{ value: 'draft', label: 'Draft' }, { value: 'live', label: 'Live' }] },
  { name: 'price', mask: 'money' },
];

const onSaved = () => { editing.value = null; reload.value++; };
</script>

<template>
  <div>
    <ShTable endpoint="admin/widgets:list" :columns="columns" :actions="actions"
             :reload="reload" searchable sort-by="created_at" sort-method="desc" cache />

    <!-- standalone dialog + form, driven by `editing`; :key re-seeds the form per row -->
    <ShDialog :open="!!editing" title="Edit widget" @update:open="v => { if (!v) editing = null }">
      <ShForm
        v-if="editing"
        :key="editing.id"
        action="admin/widgets:update"
        :fields="fields"
        :current-data="editing"
        submit-label="Save changes"
        success-message="Widget updated"
        @success="onSaved"
      />
    </ShDialog>
  </div>
</template>
```

> Often cleaner: put a `ShDialogForm` **in the actions column** via the `#actions`
> slot, so every row carries its own trigger and you need no `editing` state — see
> `sh-tailwind-tables` examples.md #4.

```php
#[Permission('widgets.update')]
public function update(?int $id = null): array
{
    $id ??= request()->integer('id');           // ShForm sent hidden `id` from currentData
    $widget = Widget::findOrFail($id);
    $data = Validator::validate(request()->all(), [
        'name'   => ['required', 'string', 'max:255'],
        'status' => ['required', Rule::in(['draft', 'live'])],
        'price'  => ['nullable', 'numeric', 'min:0'],
    ]);
    $widget->update($data);

    return ['status' => 'success', 'widget' => $widget->fresh()];
}
```

---

## 3. Self-service edit — `auth/user`, no id sent

`resources/js/pages/profile/index.vue` (real)

```vue
<script setup>
import { useStreamline, useUserStore } from '@iankibetsh/sh-core';
import { ShDialogForm } from '@iankibetsh/sh-tailwind';
import { computed } from 'vue';

const userStore = useUserStore();
const { getActionUrl } = useStreamline('auth/user');
const user = computed(() => userStore.user);

const profileFields = [
  { name: 'name', label: 'Full name', required: true },
  { name: 'phone', type: 'phone', label: 'Phone number', countryCode: 'KE', required: true },
];
const refreshUser = () => userStore.fetchUser('auth/user:current');
</script>

<template>
  <ShDialogForm
    title="Edit profile"
    :action="getActionUrl('updateProfile')"
    :fields="profileFields"
    :current-data="user"
    :hidden-id="false"          <!-- do NOT send an id; the server uses the auth user -->
    submit-label="Save profile"
    success-message="Profile updated"
    @success="refreshUser"
  >
    <template #trigger><Pencil :size="17" /> Edit profile</template>
  </ShDialogForm>
</template>
```

---

## 4. Password change — extra confirmation field, `currentData` = id only

```vue
<ShDialogForm
  title="Reset administrator password"
  :action="getActionUrl('resetPassword')"
  :fields="[
    { name: 'password', type: 'password', label: 'New password', helper: 'Use at least 8 characters.', required: true },
    { name: 'password_confirmation', type: 'password', label: 'Confirm password', required: true },
  ]"
  :current-data="{ id: admin.id }"
  submit-label="Update password"
  success-message="Administrator password updated"
>
  <template #trigger><KeyRound :size="17" /> Reset password</template>
</ShDialogForm>
```

```php
#[Permission('admins.reset_password')]
public function updatePassword(?int $id = null): array
{
    $id ??= request()->integer('id');
    $user = User::whereIn('role', ['admin', 'super_admin'])->findOrFail($id);
    $data = Validator::validate(request()->all(), [
        'password' => ['required', 'string', 'min:8', 'confirmed'],  // maps password_confirmation
    ]);
    $user->update(['password' => $data['password']]);

    return ['status' => 'success', 'message' => 'Administrator password updated successfully.'];
}
```

---

## 5. Options loaded from the server

```vue
<ShForm
  action="admin/widgets:create"
  :fields="[
    { name: 'name', required: true },
    { name: 'category_id', label: 'Category', options: { url: 'admin/widgets:categoryOptions' } },
    { name: 'owners', type: 'suggest', multiple: true, label: 'Owners',
      options: { url: 'admin/admins:list' } },
  ]"
  submit-label="Create"
/>
```

`SelectInput` calls the endpoint with `{ all: 1 }`; return an array or `{ data: [...] }`
of `{ id, name }` (or `{ value, label }`).

---

## 6. Multi-step signup wizard

```vue
<ShForm
  action="auth/guest:register"
  :fields="[
    { name: 'name', required: true },
    { name: 'email', type: 'email', required: true },
    { name: 'phone', type: 'phone', countryCode: 'KE', required: true },
    { name: 'password', type: 'password', required: true },
    { name: 'company', label: 'Company name' },
  ]"
  :steps="[
    { title: 'You',       fields: ['name', 'email'] },
    { title: 'Security',  fields: ['phone', 'password'] },
    { title: 'Company',   fields: ['company'] },
  ]"
  submit-label="Create account"
  success-message="Welcome aboard!"
  @success="() => router.push('/dashboard')"
/>
```

A `422` on any field jumps the wizard back to the step containing it.

---

## 7. Form scoped to a parent record (sub-action, id in the endpoint)

When the action belongs to a parent (`wallets:adjust`, `orders:addNote`) and there's
no natural `id` field, put the id in the endpoint with `getActionUrl(method, id)` —
it becomes the method's `params[0]`.

```vue
<script setup>
import { useStreamline } from '@iankibetsh/sh-core';
import { ShForm } from '@iankibetsh/sh-tailwind';
import { useRoute } from 'vue-router';

const route = useRoute();
const walletId = Number(route.params.id);
const { getActionUrl } = useStreamline('admin/wallets', walletId);
const emit = defineEmits(['adjusted']);
</script>

<template>
  <ShForm
    :action="getActionUrl('adjust', walletId)"
    :fields="[
      { name: 'amount', mask: 'money', required: true, helper: 'Positive to credit, negative to debit.' },
      { name: 'reason', type: 'textarea', rows: 3, required: true },
    ]"
    submit-label="Adjust balance"
    success-message="Balance adjusted"
    @success="emit('adjusted')"
  />
</template>
```

```php
#[Permission('wallets.adjust')]
public function adjust(int $walletId): array          // params[0] from the endpoint
{
    $data = Validator::validate(request()->all(), [   // amount + reason from the body
        'amount' => ['required', 'numeric', 'not_in:0'],
        'reason' => ['required', 'string', 'max:500'],
    ]);
    $wallet = Wallet::findOrFail($walletId);
    $tx = $wallet->adjustBy($data['amount'], $data['reason']);
    ShRepository::storeLog('wallet_adjusted', "Adjusted {$wallet->ref} by {$data['amount']}", $wallet);

    return ['status' => 'success', 'transaction' => $tx];
}
```

Do **not** expect `$this->wallet` (constructor) to be set here — `ShForm` calls
`adjust` directly with the constructor at defaults. The id must be a method parameter.
See `sh-frontend-data` → "getActionUrl(method, ...params)".
