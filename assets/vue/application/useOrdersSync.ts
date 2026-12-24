import { computed, ref, type Ref } from 'vue';
import type { Service } from '../domain/service.ts';
import { isReady } from '../composables/useServices.ts';
import { useServiceImporters } from './useServiceImporters.ts';

interface Services {
    added: Ref<Service[]>;
    load: () => Promise<void>;
}

export function useOrdersSync(services: Services, reloads: Array<() => Promise<unknown>>) {
    const { importers } = useServiceImporters(services.added);
    const readyImporters = computed(() => importers.value.filter((importer) => isReady(importer.service)));
    const syncing = ref(false);

    async function sync() {
        syncing.value = true;
        try {
            for (const importer of readyImporters.value) {
                await importer.run();
            }
        } finally {
            try {
                await Promise.all([...reloads.map((reload) => reload()), services.load()]);
            } finally {
                syncing.value = false;
            }
        }
    }

    return { importers, readyImporters, syncing, sync };
}
