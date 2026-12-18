import { computed, onMounted } from 'vue';
import { intlLocale } from '../i18n/locale.js';
import { announceConnectionOutcome } from './announceConnectionOutcome.ts';
import { useProducts } from './useProducts.js';
import { useServiceImporters } from './useServiceImporters.js';
import { useServices } from './useServices.js';

export interface Service { key: string; label: string; connection?: unknown }

export interface Importer {
    service: Service;
    run: () => Promise<boolean>;
    loadItems: () => Promise<void>;
    unlinked: { value: unknown[] };
}

interface ServicesApi {
    services: { value: Service[] };
    load: () => Promise<void>;
    remove: (key: string) => Promise<unknown>;
    disconnect: (key: string) => Promise<unknown>;
}

interface ImportersApi {
    importers: { value: Importer[] };
    importerOf: (service: Service) => Importer | undefined;
    importingSales: { value: string | null };
}

export function useConnectedServices() {
    const servicesApi = useServices();
    const services: ServicesApi = servicesApi;
    const { articles: products, loadError: productsError, load: loadProducts } = useProducts();
    const { importers, importerOf, importingSales }: ImportersApi = useServiceImporters(servicesApi.added);
    const allAdded = computed(() => services.services.value.every((service) => service.connection));
    const available = computed(() => new Intl.ListFormat(intlLocale() ?? undefined, { type: 'disjunction' }).format(services.services.value.map((service) => service.label)));

    async function loadServices() {
        await services.load();
        await Promise.all(importers.value.map((importer) => importer.loadItems()));
    }

    onMounted(async () => {
        await Promise.all([loadServices(), loadProducts()]);
        announceConnectionOutcome(services.services.value);
    });

    return { services, importers, importerOf, importingSales, loadServices, products, productsError, loadProducts, allAdded, available };
}

export type ConnectedServices = ReturnType<typeof useConnectedServices>;
