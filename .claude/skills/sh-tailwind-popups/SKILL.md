---
name: sh-tailwind-popups
description: >-
  URL-driven dialogs and drawers in the Vue SPA (ShPopups). Use when an overlay
  should survive a refresh, be shareable as a link, close on the browser Back
  button, or open another overlay on top: view/edit a record from a table row, a
  detail drawer, a "new X" form reachable by URL. Covers registering popups,
  <ShPopups />, ShPopupLink, usePopups().open(), ShTable `popup:` actions,
  popup components and prop coercion, stacking, route-meta popups, and close
  reasons. For a throwaway local overlay use ShDialog/ShDrawer (sh-tailwind-dialogs).
---

# ShPopups — overlays that live in the URL

Already set up in this app (`<ShPopups />` in `App.vue`, registry in `app.js`).

**Full API** (options, URL format, stacking, route-meta popups, close reasons,
`ShPopupForm`) is in the installed package:
`node_modules/@iankibetsh/sh-tailwind/documentation/popups.md`.

**Live example in this repo:** `resources/js/pages/(admin)/activity-logs/index.vue` (row
click + Details) → `resources/js/pages/(admin)/activity-logs/components/ActivityLogDetails.vue`, backed by
`ActivityLogsStream::show()`; registered in `resources/js/app.js`, host in `App.vue`.

## When to use which

| Need | Use |
|---|---|
| View/edit a record from a list; should survive refresh / be linkable | **popup** (this skill) |
| Popup opens another (view → edit) | **popup** (stacks natively) |
| Local UI state only (filters drawer, "are you sure" with custom content) | `ShDialog` / `ShDrawer` (`sh-tailwind-dialogs`) |
| A one-off form with its own button | `ShDialogForm` (`sh-tailwind-forms`) |

## Setup (once)

```js
// resources/js/app.js
app.use(ShTailwind, {
  // ...existing options
  popups: {
    // popups live in their feature's components/ folder (never a route)
    ViewWidget: () => import('@/pages/(admin)/widgets/components/ViewWidget.vue'),
    EditWidget: () => import('@/pages/(admin)/widgets/components/EditWidget.vue'),
  },
});
```

```vue
<!-- App.vue -->
<RouterView />
<ShPopups />
```

Only names in `popups` can be opened (a crafted URL can't mount arbitrary
components). Names match case-insensitively; `-`/`_` ignored.

## Open one

```vue
<ShPopupLink comp="ViewWidget" type="drawer" title="Widget" :props="{ id: widget.id }">View</ShPopupLink>
```

```js
import { usePopups } from '@iankibetsh/sh-tailwind';
const popups = usePopups();
popups.open('EditWidget', { title: 'Edit widget', size: 'lg', props: { id: 5 },
                            onClose: ({ reason }) => reason === 'success' && reload() });
```

From `ShTable` (props default to `{ id: row.id }`; the table reloads after a form success):

```js
const actions = [
  { label: 'View', popup: { comp: 'ViewWidget', type: 'drawer', title: '{name}' } },
  { label: 'Edit', popup: 'EditWidget' },
];
```

`props` go in the URL, so **primitives only**: pass an id and load the record
inside the popup, never the object.

## Write the popup component

```vue
<script setup>
import { ref, onMounted } from 'vue';
import { ShForm, usePopupContext } from '@iankibetsh/sh-tailwind';
import { shApis } from '@iankibetsh/sh-core';

const props = defineProps({ id: { type: Number, required: true } }); // "5" in URL → 5
const popup = usePopupContext(); // { close(result), layer }
const widget = ref(null);
// `show` is not in the demo WidgetsStream — add one returning ['widget' => …]
// (sh-streamline-backend), and check "Return shapes" in sh-frontend-data
onMounted(async () => {
  const { data } = await shApis.doPost('admin/widgets:show', { id: props.id });
  widget.value = data.widget;
});
</script>

<template>
  <ShForm v-if="widget" action="admin/widgets:update" :fields="['name', 'status']"
          :current-data="widget" success-message="Saved" />
</template>
```

- **Declare every prop you read.** URL strings are coerced to the declared type
  (`Number`, `Boolean`, `Array` from `a,b`, `Object` from JSON). Undeclared keys
  are not passed. Raw values are in `usePopupContext().layer.params`.
- A nested `ShForm` **closes the popup on success** (reason `success`). Don't wire it.
- `popup.close({ reload: true })` closes it and makes an opening `ShTable` reload.
- Open another popup from inside with `usePopups().open(...)`. It stacks on top.
  Escape and Back close the top one first.

## Checklist

- [ ] Component registered in the plugin's `popups` (lazy import)
- [ ] `<ShPopups />` mounted once in `App.vue`
- [ ] Props declared with types; ids, not objects, passed through the URL
- [ ] Let nested `ShForm` auto-close; don't call `close()` on success yourself
- [ ] Route popup parents have no `<RouterView>`
