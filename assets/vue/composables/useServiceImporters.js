import { computed } from 'vue';
import { useImport } from './useImport.js';

export function useServiceImporters(added) {
    const byKey = new Map();

    const importers = computed(() => added.value.map((service) => {
        if (!byKey.has(service.key)) byKey.set(service.key, useImport(service));
        const importer = byKey.get(service.key);
        return importer.service === service ? importer : { ...importer, service };
    }));

    const importerOf = (service) => importers.value.find((importer) => importer.service.key === service.key);
    const importingSales = computed(() => importers.value.find((importer) => importer.importing.value)?.service.key ?? null);

    return { importers, importerOf, importingSales };
}
