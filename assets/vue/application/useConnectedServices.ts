import { computed, onMounted } from 'vue';
import { intlLocale } from '../i18n/locale.js';
import { announceConnectionOutcome } from './announceConnectionOutcome.ts';
import { useProducts } from '../composables/useProducts.ts';
import { useServiceImporters } from './useServiceImporters.ts';
import { useServices } from '../composables/useServices.ts';

export function useConnectedServices() {
    const services = useServices();
    const { articles: products, loadError: productsError, load: loadProducts } = useProducts();
    const { importers, importerOf, importingSales } = useServiceImporters(services.added);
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
