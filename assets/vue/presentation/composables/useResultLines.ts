import type { PeriodResult, SalesFigures } from '../../domain/dashboard.ts';

const MINUS = '−';
const OPTIONAL_COSTS = ['supplies', 'consumedSupplies', 'channelCosts'] as const;

interface ResultLabels {
    label: (key: string) => string;
    urssafHint: string;
    artistAuthorHint?: string;
    turnoverOpen?: boolean;
}

interface ResultLine {
    key: string;
    label: string;
    amount: number;
    sign?: string;
    hint?: string | undefined;
    open?: boolean;
}

export interface ResultGroup {
    key: string;
    title?: string;
    result?: number;
    lines: ResultLine[];
}

export function resultGroups(total: SalesFigures & Partial<PeriodResult>, { label, urssafHint, artistAuthorHint, turnoverOpen = false }: ResultLabels): ResultGroup[] {
    const cost = (key: 'costOfGoods' | 'expenses' | (typeof OPTIONAL_COSTS)[number]) => ({ key, label: label(key), amount: total[key], sign: MINUS });
    const { commissions = 0, commissionContributions = 0 } = total;
    const sales: ResultGroup = {
        key: 'sales',
        lines: [
            { key: 'turnover', label: label('turnover'), amount: total.turnover, open: turnoverOpen },
            cost('costOfGoods'),
            ...OPTIONAL_COSTS.filter((key) => total[key] > 0).map(cost),
            cost('expenses'),
            { key: 'urssaf', label: 'URSSAF', hint: urssafHint, amount: total.urssaf, sign: MINUS },
            ...(total.donations > 0 ? [{ key: 'donations', label: label('donations'), amount: total.donations, sign: '+' }] : []),
        ],
    };
    if (commissions === 0) return [sales];

    const commissionResult = commissions - commissionContributions;
    return [
        { ...sales, title: label('salesGroup'), result: total.result - commissionResult },
        {
            key: 'commissions',
            title: label('commissionsGroup'),
            result: commissionResult,
            lines: [
                { key: 'commissions', label: label('commissions'), amount: commissions },
                { key: 'commissionContributions', label: label('commissionContributions'), hint: artistAuthorHint, amount: commissionContributions, sign: MINUS },
            ],
        },
    ];
}
