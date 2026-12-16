import { computed, ref, shallowRef } from 'vue';

export function useServiceModal() {
    const modalOpen = ref(false);
    const editing = ref(null);
    const linking = shallowRef(null);
    const linkerOpen = computed({
        get: () => linking.value !== null,
        set: (open) => { if (!open) linking.value = null; },
    });

    function openAdd() {
        editing.value = null;
        modalOpen.value = true;
    }

    function openEdit(service) {
        editing.value = service;
        modalOpen.value = true;
    }

    return { modalOpen, editing, linking, linkerOpen, openAdd, openEdit };
}
