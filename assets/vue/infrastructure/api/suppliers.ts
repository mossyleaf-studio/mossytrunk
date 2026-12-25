import type { Ref } from 'vue';
import type { Supplier, SupplierPayload } from '../../domain/supplier.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/suppliers';

export const loadSuppliers = (target: Ref<Supplier[]>, failure: Ref<Error | null>) => api.load(url, target, failure);
export const saveSupplier = (id: string | null | undefined, payload: SupplierPayload) => (id
    ? api.put<Supplier>(`${url}/${id}`, payload)
    : api.post<Supplier>(url, payload));
