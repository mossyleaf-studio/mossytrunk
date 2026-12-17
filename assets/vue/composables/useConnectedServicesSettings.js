import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { connectionOutcome } from './connectedServiceMessages.js';
import { useCatalogueSync } from './useCatalogueSync.js';
import { useProducts } from './useProducts.js';
import { takeQuery } from './useQueryState.js';
import { useServiceImporters } from './useServiceImporters.js';
import { useServiceModal } from './useServiceModal.js';
import { useServices } from './useServices.js';
import { useToast } from './useToast.js';
import { intlLocale } from '../i18n/locale.js';

export function useConnectedServicesSettings() {
    const { t } = useI18n();
    const services = useServices();
    const toast = useToast();
    const { articles: products, loadError: productsError, load: loadProducts } = useProducts();
    const { importers, importerOf, importingSales } = useServiceImporters(services.added);
    const modal = useServiceModal();
    const catalogue = useCatalogueSync({ services, importerOf, loadProducts });
    const allAdded = computed(() => services.services.value.every((service) => service.connection));
    const available = computed(() => new Intl.ListFormat(intlLocale(), { type: 'disjunction' }).format(services.services.value.map((service) => service.label)));

    async function loadServices() {
        await services.load();
        await Promise.all(importers.value.map((importer) => importer.loadItems()));
    }

    async function importSales(service) {
        const importer = importerOf(service);
        if (await importer?.run()) {
            await Promise.all([services.load(), loadProducts()]);
        }
        return importer;
    }

    async function reimport(importer) {
        await importSales(importer.service);
        if (importer.unlinked.value.length === 0) {
            modal.linking.value = null;
        }
    }

    async function onItemLinked(importer, item) {
        toast.success(t('settings.connected.itemLinked', { label: item.label }));
        await Promise.all([importer.loadItems(), services.load()]);
    }

    async function onSaved(service, added) {
        toast.success(t(added ? 'settings.services.added' : 'settings.services.updated', { label: service.label }));
        await loadServices();
    }

    async function run(action, message) {
        await toast.attempt(action, message);
        await loadServices();
    }

    function announceConnectionOutcome() {
        const outcome = takeQuery('connection');
        const serviceKey = takeQuery('service');
        const label = services.services.value.find((candidate) => candidate.key === serviceKey)?.label;
        const announcement = connectionOutcome(outcome, label);
        if (announcement) toast[announcement.tone](announcement.message);
    }

    const onRemove = (service) => run(() => services.remove(service.key), t('settings.services.removed', { label: service.label }));
    const onDisconnect = (service) => run(() => services.disconnect(service.key), t('settings.services.disconnected', { label: service.label }));

    onMounted(async () => {
        await Promise.all([loadServices(), loadProducts()]);
        announceConnectionOutcome();
    });

    return {
        ...modal,
        ...catalogue,
        allAdded,
        available,
        importSales,
        importerOf,
        importingSales,
        importers,
        onDisconnect,
        onItemLinked,
        onRemove,
        onSaved,
        products,
        productsError,
        loadProducts,
        reimport,
        services,
    };
}
