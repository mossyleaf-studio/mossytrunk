import { ref, type Ref } from 'vue';
import type { SalesChannel } from '../domain/channel.ts';
import { useApi } from '../infrastructure/useApi.ts';

const CHANNELS_URL = '/api/sales-channels';

type Payload = Record<string, unknown>;

export function useSalesChannels() {
    const api = useApi();
    const channels = ref<SalesChannel[]>([]);
    const loadError = ref<Error | null>(null);

    async function load() {
        await api.load(CHANNELS_URL, channels, loadError);
    }

    const create = (payload: Payload) => api.post(CHANNELS_URL, payload);
    const update = (id: string, payload: Payload) => api.put(`${CHANNELS_URL}/${id}`, payload);
    const remove = (id: string) => api.del(`${CHANNELS_URL}/${id}`);
    const loadOne = (id: string, target: Ref<SalesChannel | null>, failure: Ref<Error | null>) => api.load(`${CHANNELS_URL}/${id}`, target, failure);
    const setPrice = (productId: string, channelId: string, price: number | null, custom: boolean, format: string | null = null) => api.put(`/api/products/${productId}/channel-prices/${channelId}`, { price, custom, format });

    const offerSupplies = (id: string, supplyIds: string[]) => api.put(`${CHANNELS_URL}/${id}/supplies`, { supplyIds });

    const addCost = (id: string, payload: Payload) => api.post(`${CHANNELS_URL}/${id}/costs`, payload);
    const reviseCost = (id: string, costId: string, payload: Payload) => api.put(`${CHANNELS_URL}/${id}/costs/${costId}`, payload);
    const removeCost = (id: string, costId: string) => api.del(`${CHANNELS_URL}/${id}/costs/${costId}`);

    return { channels, loadError, load, loadOne, create, update, remove, setPrice, offerSupplies, addCost, reviseCost, removeCost };
}
