import { computed, shallowRef, watch } from 'vue';
import { useApi } from './useApi.ts';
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
            const known = byKey.get(service.key);
            if (known?.service !== service) byKey.set(service.key, createImporter(service, api, toast, known));
            return byKey.get(service.key);
        });
    }, { immediate: true, flush: 'sync' });

    const importerOf = (service) => importers.value.find((importer) => importer.service.key === service.key);
    const importingSales = computed(() => importers.value.find((importer) => importer.importing.value)?.service.key ?? null);

    return { importers, importerOf, importingSales };
}
