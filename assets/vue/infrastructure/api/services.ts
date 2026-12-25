import type { Ref } from 'vue';
import type { CatalogueImportReport, PublishedCatalogue, PublishedReferences, Service, ServiceAccess } from '../../domain/service.ts';
import type { ExternalItem, ImportReport, LinkedLine } from '../../domain/serviceImport.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/services';

export const loadServices = (target: Ref<Service[]>) => api.load(url, target);
export const addService = (service: string, access: ServiceAccess) => api.post(url, { service, ...access });
export const updateService = (service: string, access: ServiceAccess) => api.put(`${url}/${service}`, access);
export const removeService = (service: string) => api.del(`${url}/${service}`);
export const disconnectService = (service: string) => api.del(`${url}/${service}/authorization`);

export function importCatalogue(service: string, file: File) {
    const data = new FormData();
    data.append('file', file);
    return api.post<CatalogueImportReport>(`${url}/${service}/catalogue`, data);
}

export const readCatalogue = (service: string) => api.post<CatalogueImportReport>(`${url}/${service}/catalogue/read`);
export const publishReferences = (service: string) => api.post<PublishedReferences>(`${url}/${service}/references`);
export const publishCatalogue = (service: string) => api.post<{ sales: ImportReport; catalogue: PublishedCatalogue }>(`${url}/${service}/catalogue/publish`);
export const importSales = (service: string) => api.post<ImportReport>(`${url}/${service}/import`);
export const loadServiceItems = (service: string, target: Ref<ExternalItem[]>) => api.load(`${url}/${service}/items`, target);
export const linkServiceItem = (service: string, itemId: string, lines: LinkedLine[], outsideCatalogue: boolean) => (outsideCatalogue
    ? api.put(`${url}/${service}/items/${itemId}/outside-catalogue`, undefined)
    : api.put(`${url}/${service}/items/${itemId}`, { lines }));
