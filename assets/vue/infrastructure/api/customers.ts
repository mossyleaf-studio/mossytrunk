import type { Ref } from 'vue';
import type { Customer, CustomerPayload } from '../../domain/customer.ts';
import { useApi } from '../useApi.ts';

const api = useApi();
const url = '/api/customers';

export const loadCustomers = (target: Ref<Customer[]>, failure: Ref<Error | null>) => api.load(url, target, failure);
export const createCustomer = (payload: CustomerPayload) => api.post<Customer>(url, payload);
export const updateCustomer = (id: string, payload: CustomerPayload) => api.put<Customer>(`${url}/${id}`, payload);
export const deleteCustomer = (id: string) => api.del(`${url}/${id}`);
