import { useI18n } from 'vue-i18n';
import type { ConnectedServices, Importer } from './useConnectedServices.ts';
import type { useServiceModal } from './useServiceModal.js';
import { useToast } from './useToast.ts';

type Service = Importer['service'];

export function useServiceImport({ services, importerOf, loadProducts }: ConnectedServices, { linking }: Pick<ReturnType<typeof useServiceModal>, 'linking'>) {
    const { t } = useI18n();
    const toast = useToast();

    async function importSales(service: Service) {
        const importer = importerOf(service);
        if (await importer?.run()) {
            await Promise.all([services.load(), loadProducts()]);
        }
        return importer;
    }

    async function reimport(importer: Importer) {
        await importSales(importer.service);
        if (importer.unlinked.value.length === 0) {
            linking.value = null;
        }
    }

    async function onItemLinked(importer: Importer, item: { label: string }) {
        toast.success(t('settings.connected.itemLinked', { label: item.label }));
        await Promise.all([importer.loadItems(), services.load()]);
    }

    return { importSales, reimport, onItemLinked };
}
