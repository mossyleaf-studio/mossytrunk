import type { SalesFigures } from '../types/dashboard.ts';

const MINUS = '−';
const OPTIONAL_COSTS = ['supplies', 'consumedSupplies', 'channelCosts'] as const;

interface ResultLabels {
    label: (key: string) => string;
    urssafHint: string;
    turnoverOpen?: boolean;
}

export function resultLines(total: SalesFigures, { label, urssafHint, turnoverOpen = false }: ResultLabels) {
    const cost = (key: 'costOfGoods' | 'expenses' | (typeof OPTIONAL_COSTS)[number]) => ({ key, label: label(key), amount: total[key], sign: MINUS });
    return [
        { key: 'turnover', label: label('turnover'), amount: total.turnover, open: turnoverOpen },
        cost('costOfGoods'),
        ...OPTIONAL_COSTS.filter((key) => total[key] > 0).map(cost),
        cost('expenses'),
        { key: 'urssaf', label: 'URSSAF', hint: urssafHint, amount: total.urssaf, sign: MINUS },
        ...(total.donations > 0 ? [{ key: 'donations', label: label('donations'), amount: total.donations, sign: '+' }] : []),
    ];
}
