import type { CommissionWork, CommissionWorkPayload, CommissionWorkPreview } from '../domain/commissionWork.ts';
import type { Ref } from 'vue';
import { useApi } from '../infrastructure/useApi.ts';

export function plannedDays(days: number, margin: number): number {
    const halves = days * 2;
    const scaled = halves * (100 + margin);
    return Math.max(halves, ((scaled - (scaled % 200)) / 200) * 2) / 2;
}

export function useCommissionWork(commissionId: string) {
    const api = useApi();
    const url = `/api/commissions/${commissionId}/work`;

    return {
        load: (work: Ref<CommissionWork | null>, loadError: Ref<Error | null>) => api.load(url, work, loadError),
        preview: (payload: CommissionWorkPayload) => api.query<CommissionWorkPreview>(`${url}/preview`, payload),
        save: (payload: CommissionWorkPayload) => api.put(url, payload),
        tick: (done: boolean) => api.put(`${url}/done`, { done }),
        remove: () => api.del(url),
    };
}
