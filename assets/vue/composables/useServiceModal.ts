import { computed, ref, shallowRef } from 'vue';
import type { Service } from '../domain/service.ts';
import type { Importer } from './useServiceImporters.ts';

export function useServiceModal() {
    const modalOpen = ref(false);
    const editing = ref<Service | null>(null);
    const linking = shallowRef<Importer | null>(null);
    const linkerOpen = computed({
        get: () => linking.value !== null,
        set: (open) => { if (!open) linking.value = null; },
    });

    function openAdd() {
        editing.value = null;
        modalOpen.value = true;
    }

    function openEdit(service: Service) {
        editing.value = service;
        modalOpen.value = true;
    }

    return { modalOpen, editing, linking, linkerOpen, openAdd, openEdit };
}
