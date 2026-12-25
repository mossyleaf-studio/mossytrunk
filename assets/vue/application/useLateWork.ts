import type { OverdueItem } from '../domain/lateWork.ts';
import { previewLateReleases, replanLateReleases, tickReleaseStep } from '../infrastructure/api/planning.ts';

export function useLateWork() {
    return {
        preview: previewLateReleases,
        replan: replanLateReleases,
        tickSteps: async (item: OverdueItem, labels: string[], reload: () => Promise<unknown>) => {
            try {
                for (const step of labels) await tickReleaseStep(item.id, step, true);
            } catch (error) {
                await reload();
                throw error;
            }
        },
    };
}
