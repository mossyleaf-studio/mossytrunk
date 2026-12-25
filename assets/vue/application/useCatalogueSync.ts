import { ref, type Ref } from 'vue';
import { publishCatalogue, publishReferences } from '../infrastructure/api/services.ts';
import type { CatalogueImportReport, Service } from '../domain/service.ts';
import { catalogueImportedMessage, cataloguePublishedMessage, catalogueUnprotectedMessage, referencesPublishedMessage } from './connectedServiceMessages.ts';
import { useToast } from './useToast.ts';
import type { Importer } from './useServiceImporters.ts';
import type { useServices } from './useServices.ts';

interface CatalogueSyncDeps {
    services: Pick<ReturnType<typeof useServices>, 'load'>;
    importerOf: (service: Service) => Importer | undefined;
    loadProducts: () => Promise<unknown>;
}

export function useCatalogueSync({ services, importerOf, loadProducts }: CatalogueSyncDeps) {
    const toast = useToast();
    const importingCatalogue = ref<string | null>(null);
    const publishingCatalogue = ref<string | null>(null);

    const reload = (service: Service) => Promise.all([importerOf(service)?.loadItems(), services.load(), loadProducts()]);

    async function whileBusy(state: Ref<string | null>, service: Service, action: () => Promise<void>) {
        state.value = service.key;
        await toast.attempt(action);
        state.value = null;
    }

    async function track(state: Ref<string | null>, service: Service, action: () => Promise<void>) {
        await whileBusy(state, service, action);
        await reload(service);
    }

    const onImportCatalogue = (service: Service, importing: () => Promise<CatalogueImportReport>) => track(importingCatalogue, service, async () => {
        toast.success(catalogueImportedMessage(service, await importing()));
    });

    const onPublishCatalogue = (service: Service) => track(publishingCatalogue, service, async () => {
        const publication = await publishCatalogue(service.key);
        toast.success(cataloguePublishedMessage(publication));
        const warning = catalogueUnprotectedMessage(publication.sales);
        if (warning) toast.warning(warning);
    });

    const onPublishReferences = (service: Service) => toast.attempt(async () => {
        toast.success(referencesPublishedMessage(service, await publishReferences(service.key)));
    });

    return { importingCatalogue, publishingCatalogue, onImportCatalogue, onPublishCatalogue, onPublishReferences };
}
