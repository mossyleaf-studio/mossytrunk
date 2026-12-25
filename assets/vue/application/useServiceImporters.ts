import { computed, shallowRef, watch, type Ref } from 'vue';
import type { Service } from '../domain/service.ts';
import { createImporter } from './useImport.ts';

export type Importer<S extends { key: string } = Service> = ReturnType<typeof createImporter<S>>;

export function useServiceImporters<S extends { key: string } = Service>(added: Ref<S[]>) {
    const byKey = new Map<string, Importer<S>>();
    const importers = shallowRef<Importer<S>[]>([]);

    watch(added, (services) => {
        const keys = new Set(services.map((service) => service.key));
        byKey.forEach((_, key) => keys.has(key) || byKey.delete(key));
        importers.value = services.map((service) => {
            const known = byKey.get(service.key);
            if (known?.service === service) return known;
            const created = createImporter(service, known);
            byKey.set(service.key, created);
            return created;
        });
    }, { immediate: true, flush: 'sync' });

    const importerOf = (service: Pick<S, 'key'>) => importers.value.find((importer) => importer.service.key === service.key);
    const importingSales = computed(() => importers.value.find((importer) => importer.importing.value)?.service.key ?? null);

    return { importers, importerOf, importingSales };
}
