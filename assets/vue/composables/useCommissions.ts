import { ref, type Ref } from 'vue';
import { useApi } from '../infrastructure/useApi.ts';
import { isCommission, isCommissionSummaries } from '../infrastructure/payloadGuards.ts';
import type { Commission, CommissionPayload, CommissionSummary } from '../domain/commission.ts';

export function useCommissions() {
    const api = useApi();
    const commissions = ref<CommissionSummary[]>([]);
    const loadError = ref<Error | null>(null);

    async function load() {
        await api.load('/api/commissions', commissions, loadError, isCommissionSummaries);
    }

    const loadOne = (id: string, target: Ref<Commission | null>, failure: Ref<Error | null>) => api.load(`/api/commissions/${id}`, target, failure, isCommission);
    const create = (payload: CommissionPayload) => api.post('/api/commissions', payload);
    const update = (id: string, payload: CommissionPayload) => api.put(`/api/commissions/${id}`, payload);
    const remove = (id: string) => api.del(`/api/commissions/${id}`);
    const pay = (id: string, paidOn: string) => api.post(`/api/commissions/${id}/payment`, { paidOn });
    const unpay = (id: string) => api.del(`/api/commissions/${id}/payment`);

    return { commissions, loadError, load, loadOne, create, update, remove, pay, unpay };
}
