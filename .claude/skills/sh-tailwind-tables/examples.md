# ShTable — complete examples

Each block: the Vue view + the Streamline `list()` (and any action methods).

---

## 1. Plain directory with search + client cache

```vue
<script setup>
import { ShTable } from '@iankibetsh/sh-tailwind';

const columns = [
  { name: 'name', label: 'Name' },
  { name: 'email', label: 'Email address' },
  { name: 'phone', label: 'Phone' },
  { name: 'role', label: 'Role' },
  { name: 'created_at', label: 'Joined', format: 'date' },
];
</script>

<template>
  <div>
    <div class="rounded-2xl border border-line bg-surface p-4 sm:p-6">
      <ShTable
        endpoint="admin/users:list"
        :columns="columns"
        search-placeholder="Search by name, email, phone, or role"
        sort-by="created_at" sort-method="desc"
        empty-message="No registered users yet."
        cache
      />
    </div>
  </div>
</template>
```

```php
#[Permission('users.list')]
public function list(): Response
{
    return User::query()
        ->select(['id', 'name', 'email', 'phone', 'role', 'created_at'])
        ->tableResponse(['name', 'email', 'phone', 'role']);
}
```

---

## 2. Joined columns, dot paths, row link, no cache

```vue
<script setup>
import { ShTable } from '@iankibetsh/sh-tailwind';

const columns = [
  { name: 'name', label: 'Name' },
  { name: 'email', label: 'Email address' },
  { name: 'department', label: 'Department' },   // aliased in the SQL select
  { name: 'role', label: 'Role' },
  { name: 'created_at', label: 'Joined', format: 'date' },
];
</script>

<template>
  <ShTable
    endpoint="admin/admins:list"
    :columns="columns"
    row-link="/admins/{id}"
    search-placeholder="Search administrators"
    sort-by="users.created_at" sort-method="desc"
    empty-message="No administrators found."
    :cache="false"
  />
</template>
```

```php
#[Permission('admins.list')]
public function list(): Response
{
    return User::query()
        ->whereIn('users.role', ['admin', 'super_admin'])
        ->leftJoin('departments', 'departments.id', '=', 'users.department_id')
        ->select([
            'users.id', 'users.name', 'users.email', 'users.role', 'users.created_at',
            'departments.name as department',
        ])
        ->tableResponse(['users.name', 'users.email', 'users.role', 'departments.name']);
}
```

Note `sort-by="users.created_at"` — table-qualified because of the join.

---

## 3. Row actions: edit dialog + destructive confirm + navigate

```vue
<script setup>
import { ShTable, ShDialog, ShForm } from '@iankibetsh/sh-tailwind';
import { ref } from 'vue';

const reload = ref(0);
const editing = ref(null);

const columns = [
  { name: 'name' },
  { name: 'status', component: StatusBadge },
  { name: 'price', format: 'money' },
  { name: 'updated_at', label: 'Updated', format: 'datetime' },
];

const fields = [
  { name: 'name', required: true },
  { name: 'status', type: 'select', options: [{ value: 'draft', label: 'Draft' }, { value: 'live', label: 'Live' }] },
  { name: 'price', mask: 'money' },
];

const actions = [
  { label: 'View', link: '/widgets/{id}' },
  { label: 'Edit', handler: (row) => (editing.value = { ...row }), permission: 'widgets.update' },
  { label: 'Suspend', url: 'admin/widgets:suspend', confirm: 'Suspend this widget? It will stop appearing publicly.',
    permission: 'widgets.update', show: (row) => row.status === 'live' },
  { label: 'Delete', class: 'text-red-600', url: 'admin/widgets:destroy',
    confirm: 'Delete permanently? This cannot be undone.', permission: 'widgets.delete' },
];

const onSaved = () => { editing.value = null; reload.value++; };
</script>

<template>
  <ShTable endpoint="admin/widgets:list" :columns="columns" :actions="actions"
           :reload="reload" searchable sort-by="updated_at" sort-method="desc" cache />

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
</template>
```

```php
#[Permission('widgets.update')]
public function suspend(int $id): array
{
    $widget = Widget::findOrFail($id);
    $widget->update(['status' => 'draft']);
    ShRepository::storeLog('widget_suspended', "Suspended widget {$widget->name}", $widget);
    return ['status' => 'success', 'message' => "{$widget->name} suspended"];
}

#[Permission('widgets.delete')]
public function destroy(int $id): array
{
    $widget = Widget::findOrFail($id);
    $widget->delete();
    ShRepository::storeLog('widget_deleted', "Deleted widget {$widget->name}");
    return ['status' => 'success', 'message' => 'Widget deleted'];
}
```

---

## 4. Per-row `ShDialogForm` via the `#actions` slot (cleanest edit pattern)

```vue
<ShTable endpoint="admin/widgets:list" :columns="columns" :actions="[]" :reload="reload">
  <template #actions="{ row }">
    <RouterLink :to="`/widgets/${row.id}`" class="text-primary-strong">View</RouterLink>

    <ShDialogForm
      title="Edit widget"
      action="admin/widgets:update"
      :fields="fields"
      :current-data="row"
      submit-label="Save"
      success-message="Widget updated"
      btn-class="text-fg-muted hover:text-fg"
      @success="reload++"
    >
      <template #trigger>Edit</template>
    </ShDialogForm>

    <ShConfirmAction
      v-if-user-can="'widgets.delete'"
      url="admin/widgets:destroy"
      :data="{ id: row.id }"
      title="Delete widget?"
      message="This cannot be undone."
      success-message="Widget deleted"
      btn-class="text-red-600"
      @success="reload++"
    >
      Delete
    </ShConfirmAction>
  </template>
</ShTable>
```

---

## 5. Bulk actions + date range

```vue
<script setup>
import { ShTable } from '@iankibetsh/sh-tailwind';
import { shApis, shRepo } from '@iankibetsh/sh-core';
import { ref } from 'vue';

const reload = ref(0);
const columns = [
  { name: 'reference', label: 'Ref' },
  { name: 'customer.name', label: 'Customer' },
  { name: 'total', format: 'money' },
  { name: 'created_at', label: 'Placed', format: 'datetime' },
];

const multiActions = [
  { label: 'Mark fulfilled', permission: 'orders.update',
    handler: async (rows) => {
      await shApis.doPost('admin/orders:fulfilMany', { ids: rows.map((r) => r.id) });
      shRepo.showToast(`${rows.length} orders marked fulfilled`);
      reload.value++;
    } },
];
</script>

<template>
  <ShTable
    endpoint="admin/orders:list"
    :columns="columns"
    :multi-actions="multiActions"
    :reload="reload"
    has-range
    sort-by="orders.created_at" sort-method="desc"
    :cache="false"
  />
</template>
```

---

## 6. Custom cell slot + `loaded` event for a summary bar

```vue
<script setup>
import { ShTable } from '@iankibetsh/sh-tailwind';
import { ref } from 'vue';
const total = ref(0);
const columns = [{ name: 'name' }, { name: 'balance', format: 'money' }, { name: 'tier' }];
</script>

<template>
  <p class="mb-3 text-sm text-fg-muted">{{ total }} accounts</p>
  <ShTable
    endpoint="admin/accounts:list"
    :columns="columns"
    @loaded="(res) => (total = res.total ?? res.meta?.total ?? 0)"
  >
    <template #cell-tier="{ value }">
      <span class="rounded bg-muted px-2 py-0.5 text-xs uppercase">{{ value || 'standard' }}</span>
    </template>
    <template #empty>
      <div class="py-10 text-center text-fg-subtle">No accounts match your filters.</div>
    </template>
  </ShTable>
</template>
```
