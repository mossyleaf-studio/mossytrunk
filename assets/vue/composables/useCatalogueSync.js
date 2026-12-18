import { ref } from 'vue';
import { catalogueImportedMessage, cataloguePublishedMessage, referencesPublishedMessage } from './connectedServiceMessages.js';
import { useToast } from './useToast.js';

export function useCatalogueSync({ services, importerOf, loadProducts }) {
    const toast = useToast();
    const importingCatalogue = ref(null);
    const publishingCatalogue = ref(null);

    const reload = (service) => Promise.all([importerOf(service)?.loadItems(), services.load(), loadProducts()]);

    async function whileBusy(state, service, action) {
        state.value = service.key;
        await toast.attempt(action);
        state.value = null;
    }

    async function track(state, service, action) {
        await whileBusy(state, service, action);
        await reload(service);
    }

    const onImportCatalogue = (service, importing) => track(importingCatalogue, service, async () => {
        toast.success(catalogueImportedMessage(service, await importing()));
    });

    const onPublishCatalogue = (service) => track(publishingCatalogue, service, async () => {
        toast.success(cataloguePublishedMessage(await services.publishCatalogue(service.key)));
    });

    const onPublishReferences = (service) => toast.attempt(async () => {
        toast.success(referencesPublishedMessage(service, await services.publishReferences(service.key)));
    });

    return { importingCatalogue, publishingCatalogue, onImportCatalogue, onPublishCatalogue, onPublishReferences };
}
