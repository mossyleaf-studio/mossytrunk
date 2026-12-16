import { computed, shallowRef, watch } from 'vue';
import { useApi } from './useApi.js';
import { createImporter } from './useImport.js';
import { useToast } from './useToast.js';

export function useServiceImporters(added) {
    const api = useApi();
    const toast = useToast();
    const byKey = new Map();
    const importers = shallowRef([]);

    watch(added, (services) => {
        const keys = new Set(services.map((service) => service.key));
        byKey.forEach((_, key) => keys.has(key) || byKey.delete(key));
        importers.value = services.map((service) => {
            if (!byKey.has(service.key)) byKey.set(service.key, createImporter(service, api, toast));
            const importer = byKey.get(service.key);
            return importer.service === service ? importer : { ...importer, service };
        });
    }, { immediate: true, flush: 'sync' });

    const importerOf = (service) => importers.value.find((importer) => importer.service.key === service.key);
    const importingSales = computed(() => importers.value.find((importer) => importer.importing.value)?.service.key ?? null);

    return { importers, importerOf, importingSales };
}
