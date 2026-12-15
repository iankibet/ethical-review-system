import { onBeforeUnmount, ref, watchEffect } from 'vue';

// Pages no longer render the layout, so a page that wants its own last
// breadcrumb (e.g. a record's name) sets it here; App's layout reads it.
export const breadcrumbLabel = ref('');

export function useBreadcrumbLabel(source) {
    watchEffect(() => {
        breadcrumbLabel.value = (typeof source === 'function' ? source() : source?.value) ?? '';
    });
    onBeforeUnmount(() => {
        breadcrumbLabel.value = '';
    });
}
