import type { Ref } from 'vue';
import type { PlacedOrderPayload, ReceivedLinePayload, SupplierOrder, SupplierOrderPayload } from '../../domain/supplierOrder.ts';
import { isSupplierOrder, isSupplierOrders } from '../payloadGuards.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/supplier-orders';

export const loadSupplierOrders = (target: Ref<SupplierOrder[]>, failure: Ref<Error | null>) => api.load(url, target, failure, isSupplierOrders);
export const loadSupplierOrder = (id: string, target: Ref<SupplierOrder | null>, failure: Ref<Error | null>) => api.load(`${url}/${id}`, target, failure, isSupplierOrder);
export const createSupplierOrder = (payload: PlacedOrderPayload) => api.post(url, payload);
export const updateSupplierOrder = (id: string, payload: SupplierOrderPayload) => api.put(`${url}/${id}`, payload);
export const deleteSupplierOrder = (id: string) => api.del(`${url}/${id}`);
export const receiveSupplierOrder = (id: string, lines: ReceivedLinePayload[]) => api.post(`${url}/${id}/reception`, { lines });
export const mergeSupplierOrders = (id: string, absorbedId: string) => api.post(`${url}/${id}/merge`, { orderId: absorbedId });
export const listSupplierOrders = () => api.get<SupplierOrder[]>(url);
