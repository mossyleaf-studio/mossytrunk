import type { PeriodResult, SalesFigures } from '../types/dashboard.ts';

const MINUS = '−';
const OPTIONAL_COSTS = ['supplies', 'consumedSupplies', 'channelCosts'] as const;

interface ResultLabels {
    label: (key: string) => string;
    urssafHint: string;
    artistAuthorHint?: string;
    turnoverOpen?: boolean;
}

export function resultLines(total: SalesFigures & Partial<PeriodResult>, { label, urssafHint, artistAuthorHint, turnoverOpen = false }: ResultLabels) {
    const cost = (key: 'costOfGoods' | 'expenses' | (typeof OPTIONAL_COSTS)[number]) => ({ key, label: label(key), amount: total[key], sign: MINUS });
    const { commissions = 0, commissionContributions = 0 } = total;
    return [
        { key: 'turnover', label: label('turnover'), amount: total.turnover, open: turnoverOpen },
        ...(commissions > 0 ? [{ key: 'commissions', label: label('commissions'), amount: commissions, sign: '+' }] : []),
        cost('costOfGoods'),
        ...OPTIONAL_COSTS.filter((key) => total[key] > 0).map(cost),
        cost('expenses'),
        { key: 'urssaf', label: 'URSSAF', hint: urssafHint, amount: total.urssaf, sign: MINUS },
        ...(commissions > 0 ? [{ key: 'commissionContributions', label: label('commissionContributions'), hint: artistAuthorHint, amount: commissionContributions, sign: MINUS }] : []),
        ...(total.donations > 0 ? [{ key: 'donations', label: label('donations'), amount: total.donations, sign: '+' }] : []),
    ];
}
