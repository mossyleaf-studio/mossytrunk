import { ref } from 'vue';
import type { SalesChannel } from '../domain/channel.ts';
import { createSalesChannel, deleteSalesChannel, loadSalesChannels, updateSalesChannel } from '../infrastructure/api/salesChannels.ts';

export function useSalesChannels() {
    const channels = ref<SalesChannel[]>([]);
    const loadError = ref<Error | null>(null);
    const load = async () => {
        await loadSalesChannels(channels, loadError);
    };

    return { channels, loadError, load, create: createSalesChannel, update: updateSalesChannel, remove: deleteSalesChannel };
}
