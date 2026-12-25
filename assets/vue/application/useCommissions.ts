import { ref } from 'vue';
import type { CommissionSummary } from '../domain/commission.ts';
import { createCommission, deleteCommission, loadCommission, loadCommissionSummaries, payCommission, unpayCommission, updateCommission } from '../infrastructure/api/commissions.ts';

export function useCommissions() {
    const commissions = ref<CommissionSummary[]>([]);
    const loadError = ref<Error | null>(null);
    const load = async () => {
        await loadCommissionSummaries(commissions, loadError);
    };

    return { commissions, loadError, load, loadOne: loadCommission, create: createCommission, update: updateCommission, remove: deleteCommission, pay: payCommission, unpay: unpayCommission };
}
