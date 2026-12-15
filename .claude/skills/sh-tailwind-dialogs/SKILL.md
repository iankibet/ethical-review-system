---
name: sh-tailwind-dialogs
description: >-
  Modal dialogs and slide-over drawers in the Vue SPA. Use whenever you need an
  overlay — a detail panel, a filter drawer, a confirmation with custom content, a
  wizard step. Covers which of ShDialog / ShDrawer / ShDialogBtn / ShDrawerBtn /
  ShDialogForm / URL popups to pick, the v-model:open contract, and how a nested
  ShForm auto-closes its host. Do NOT hand-roll <div class="fixed inset-0"> overlays.
---

# ShDialog & ShDrawer

Import from `@iankibetsh/sh-tailwind`. Teleported, animated, no Bootstrap JS. They
stack, lock body scroll, close on Escape / backdrop, and restore focus.

**Full API** (props, sizes, slots, events, `useDialog`) is in the installed package:
`node_modules/@iankibetsh/sh-tailwind/documentation/overlays.md`.

## Rule

Never write your own `<div class="fixed inset-0 z-50 …">` overlay with manual
`v-if`, transitions and scroll-lock. `pages/(admin)/departments/index.vue`
still does this for its create modal — **legacy**.

## Pick the component

| Need | Use |
|---|---|
| Centered modal, local state | `ShDialog` (`v-model:open`) |
| Modal with its own trigger button | `ShDialogBtn` |
| Edge slide-over (filters, a side panel) | `ShDrawer` / `ShDrawerBtn` |
| A **form** in a modal | `ShDialogForm` → `sh-tailwind-forms` |
| Overlay that should be **linkable**, survive refresh, close on Back, or stack (record details from a table) | URL popup → `sh-tailwind-popups` |

## Example

```vue
<script setup>
const open = ref(false);
</script>

<template>
  <button class="btn" @click="open = true">Widget details</button>

  <ShDialog v-model:open="open" title="Widget details" size="lg">
    <div class="space-y-3 text-sm">…</div>
    <template #footer="{ close }">
      <button class="rounded-lg border px-4 py-2" @click="close()">Close</button>
    </template>
  </ShDialog>

  <ShDrawer v-model:open="filtersOpen" position="end" title="Filter widgets">
    <!-- ShDrawer has no #footer slot: put actions in the body -->
  </ShDrawer>
</template>
```

An overlay holding a `ShForm` is sticky by default: backdrop clicks and Escape
don't close it, only the X / Cancel / success do. Overlays without a form close
on backdrop/Escape. Add `static` to make a non-form overlay sticky, or
`:static="false"` to let a form overlay close on backdrop/Escape.

## Nested ShForm closes its host

Any `ShForm` inside a `ShDialog` / `ShDrawer` / URL popup closes it ~600 ms after a
successful submit. To keep it open set `retain-on-success` on the `ShDialog` (or
`retain-dialog` on `ShDialogForm`). Don't close it yourself in `@success`.

## Checklist

- [ ] A component from the table above, never a custom `fixed inset-0` div
- [ ] `v-model:open` for controlled use, or a `*Btn` + `#trigger` for self-contained
- [ ] Footer actions use the slot's `{ close }`, not your own open ref
- [ ] Form inside → let it auto-close (or `retain-on-success` deliberately)
- [ ] Don't add `static` to form dialogs (already sticky); use it only for non-form overlays with work to protect
