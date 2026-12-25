import { ref } from 'vue';
import type { SalesChannel } from '../domain/channel.ts';
import { addChannelCost, loadSalesChannel, offerChannelSupplies, removeChannelCost, reviseChannelCost } from '../infrastructure/api/salesChannels.ts';

export function useSalesChannel() {
    const channel = ref<SalesChannel | null>(null);
    const loadError = ref<Error | null>(null);
    const load = async (id: string) => {
        await loadSalesChannel(id, channel, loadError);
    };

    return { channel, loadError, load, offerSupplies: offerChannelSupplies, addCost: addChannelCost, reviseCost: reviseChannelCost, removeCost: removeChannelCost };
}
