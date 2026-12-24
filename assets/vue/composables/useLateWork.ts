import type { OverdueItem, ReplanChoice, ReplanPreview } from '../domain/lateWork.ts';
import { useApi } from '../infrastructure/useApi.ts';

export function useLateWork() {
    const api = useApi();

    return {
        preview: (releases: ReplanChoice[]) => api.query<ReplanPreview>('/api/late-releases/preview', { releases }),
        replan: (releases: ReplanChoice[]) => api.post('/api/late-releases', { releases }),
        tickSteps: async (item: OverdueItem, labels: string[], reload: () => Promise<unknown>) => {
            try {
                for (const step of labels) await api.put(`/api/releases/${item.id}/steps`, { step, done: true });
            } catch (error) {
                await reload();
                throw error;
            }
        },
    };
}
