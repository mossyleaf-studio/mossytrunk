import { computed, ref, type Ref } from 'vue';
import { isReady } from './useServices.js';
import { useServiceImporters } from './useServiceImporters.js';

interface Importer {
    service: unknown;
    run: () => Promise<unknown>;
}

interface Services {
    added: Ref<unknown[]>;
    load: () => Promise<void>;
}

export function useOrdersSync(services: Services, reloads: Array<() => Promise<unknown>>) {
    const { importers } = useServiceImporters(services.added) as { importers: Ref<Importer[]> };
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
