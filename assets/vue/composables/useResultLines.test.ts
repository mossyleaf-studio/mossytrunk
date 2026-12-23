import { describe, expect, it } from 'vitest';
import { toCents } from './cents.ts';
import { resultLines } from './useResultLines.ts';

const sales = { orderCount: 1, grossSales: toCents(10), discounts: toCents(0), shipping: toCents(0), turnover: toCents(10), costOfGoods: toCents(2), supplies: toCents(0), consumedSupplies: toCents(0), channelCosts: toCents(0), expenses: toCents(0), donations: toCents(0), urssaf: toCents(1.28), result: toCents(6.72) };
const labels = { label: (key: string) => key, urssafHint: '12,8 %', artistAuthorHint: '12,17 %' };
const signedTotal = (lines: ReturnType<typeof resultLines>) => lines.reduce((sum, line) => sum + (line.sign === '−' ? -line.amount : line.amount), 0);

describe('resultLines', () => {
    it('adds the commissions and takes off their contributions', () => {
        const lines = resultLines({ ...sales, commissions: toCents(700), commissionContributions: toCents(85.19), result: toCents(621.53) }, labels);

        expect(lines.map((line) => line.key)).toEqual(['turnover', 'commissions', 'costOfGoods', 'expenses', 'urssaf', 'commissionContributions']);
        expect(signedTotal(lines)).toBe(62153);
    });

    it('shows no commission line without a paid commission', () => {
        const keys = ['turnover', 'costOfGoods', 'expenses', 'urssaf'];

        expect(resultLines(sales, labels).map((line) => line.key)).toEqual(keys);
        expect(resultLines({ ...sales, commissions: toCents(0), commissionContributions: toCents(0) }, labels).map((line) => line.key)).toEqual(keys);
    });
});
