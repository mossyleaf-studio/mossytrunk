import { computed } from 'vue';
import { t } from '../../i18n/index.js';
import { useServices } from '../../application/useServices.ts';

export function useCatalogueExports() {
    const { services, load } = useServices();
    const items = computed(() => services.value
        .filter((service) => service.exportsCatalogue)
        .map((service) => ({ label: t('products.page.exportFor', { service: service.label }), href: `/api/services/${service.key}/catalogue.csv`, download: true })));

    return { items, load };
}
