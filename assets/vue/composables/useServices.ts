import { computed, ref } from 'vue';
import type { CatalogueImportReport, PublishedCatalogue, PublishedReferences, Service } from '../domain/service.ts';
import type { ImportReport } from '../domain/serviceImport.ts';
import { useApi } from '../infrastructure/useApi.ts';

export const SALES_CONTEXTS = [
    { value: 'at_event', label: 'settings.salesContexts.atEvent.label', description: 'settings.salesContexts.atEvent.description' },
    { value: 'online', label: 'settings.salesContexts.online.label', description: 'settings.salesContexts.online.description' },
];

export const UNKNOWN_ITEMS = [
    { value: 'create_product', label: 'settings.unknownItemPolicies.createProduct.label', description: 'settings.unknownItemPolicies.createProduct.description' },
    { value: 'link_by_hand', label: 'settings.unknownItemPolicies.linkByHand.label', description: 'settings.unknownItemPolicies.linkByHand.description' },
];

export function isReady(service: Pick<Service, 'connection' | 'authorizes'>): boolean {
    const connection = service.connection;
    return Boolean(connection?.configured && (!service.authorizes || connection.authorized));
}

export function useServices() {
    const api = useApi();
    const services = ref<Service[]>([]);
    type Payload = Record<string, unknown>;

    const added = computed(() => services.value.filter((service) => service.connection));
    const ready = computed(() => added.value.filter(isReady));

    async function load() {
        await api.load('/api/services', services);
    }

    const add = (service: string, payload: Payload) => api.post('/api/services', { service, ...payload });
    const update = (service: string, payload: Payload) => api.put(`/api/services/${service}`, payload);
    const remove = (service: string) => api.del(`/api/services/${service}`);
    const disconnect = (service: string) => api.del(`/api/services/${service}/authorization`);

    function importCatalogue(service: string, file: File) {
        const data = new FormData();
        data.append('file', file);
        return api.post<CatalogueImportReport>(`/api/services/${service}/catalogue`, data);
    }

    const readCatalogue = (service: string) => api.post<CatalogueImportReport>(`/api/services/${service}/catalogue/read`);
    const publishReferences = (service: string) => api.post<PublishedReferences>(`/api/services/${service}/references`);
    const publishCatalogue = (service: string) => api.post<{ sales: ImportReport; catalogue: PublishedCatalogue }>(`/api/services/${service}/catalogue/publish`);

    return { services, added, ready, load, add, update, remove, disconnect, importCatalogue, readCatalogue, publishReferences, publishCatalogue };
}
