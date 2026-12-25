import type { Ref } from 'vue';
import type { SalesChannel } from '../../domain/channel.ts';
import type { ChannelCostPayload, ChannelPayload } from '../../domain/channelPayload.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/sales-channels';

export const loadSalesChannels = (target: Ref<SalesChannel[]>, failure: Ref<Error | null>) => api.load(url, target, failure);
export const loadSalesChannel = (id: string, target: Ref<SalesChannel | null>, failure: Ref<Error | null>) => api.load(`${url}/${id}`, target, failure);
export const createSalesChannel = (payload: ChannelPayload) => api.post(url, payload);
export const updateSalesChannel = (id: string, payload: ChannelPayload) => api.put(`${url}/${id}`, payload);
export const deleteSalesChannel = (id: string) => api.del(`${url}/${id}`);
export const offerChannelSupplies = (id: string, supplyIds: string[]) => api.put(`${url}/${id}/supplies`, { supplyIds });
export const addChannelCost = (id: string, payload: ChannelCostPayload) => api.post(`${url}/${id}/costs`, payload);
export const reviseChannelCost = (id: string, costId: string, payload: ChannelCostPayload) => api.put(`${url}/${id}/costs/${costId}`, payload);
export const removeChannelCost = (id: string, costId: string) => api.del(`${url}/${id}/costs/${costId}`);
