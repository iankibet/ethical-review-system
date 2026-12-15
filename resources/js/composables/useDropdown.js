import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';

// Open/close state for a header dropdown: closes on outside click, Escape
// and route change. Bind `root` to the wrapper element.
export function useDropdown() {
    const open = ref(false);
    const root = ref(null);
    const route = useRoute();

    const onClick = (event) => {
        if (root.value && !root.value.contains(event.target)) open.value = false;
    };
    const onKey = (event) => {
        if (event.key === 'Escape') open.value = false;
    };

    watch(() => route.fullPath, () => { open.value = false; });
    onMounted(() => {
        document.addEventListener('click', onClick);
        document.addEventListener('keydown', onKey);
    });
    onBeforeUnmount(() => {
        document.removeEventListener('click', onClick);
        document.removeEventListener('keydown', onKey);
    });

    return { open, root, toggle: () => { open.value = !open.value; } };
}
