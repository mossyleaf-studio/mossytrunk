import { describe, expect, it } from 'vitest';
import { toCents } from '../../domain/cents.ts';
import { resultGroups, type ResultGroup } from './useResultLines.ts';

const sales = { orderCount: 1, grossSales: toCents(10), discounts: toCents(0), shipping: toCents(0), turnover: toCents(10), costOfGoods: toCents(2), supplies: toCents(0), consumedSupplies: toCents(0), channelCosts: toCents(0), expenses: toCents(0), donations: toCents(0), urssaf: toCents(1.28), result: toCents(6.72) };
const labels = { label: (key: string) => key, urssafHint: '12,8 %', artistAuthorHint: '12,17 %' };
const signedTotal = (group?: ResultGroup) => group?.lines.reduce((sum, line) => sum + (line.sign === '−' ? -line.amount : line.amount), 0);
const keysOf = (groups: ResultGroup[]) => groups.map((group) => group.lines.map((line) => line.key));

describe('resultGroups', () => {
    it('separates the sales from the commissions, each with its own result', () => {
        const groups = resultGroups({ ...sales, commissionCount: 1, commissions: toCents(700), commissionContributions: toCents(85.19), result: toCents(621.53) }, labels);

        expect(keysOf(groups)).toEqual([['turnover', 'costOfGoods', 'expenses', 'urssaf'], ['commissions', 'commissionContributions']]);
        expect(groups.map((group) => group.title)).toEqual(['salesGroup', 'commissionsGroup']);
        expect(groups.map((group) => group.result)).toEqual([672, 61481]);
        expect(groups.map(signedTotal)).toEqual([672, 61481]);
    });

    it('shows one untitled group without a paid commission', () => {
        const keys = [['turnover', 'costOfGoods', 'expenses', 'urssaf']];

        expect(keysOf(resultGroups(sales, labels))).toEqual(keys);
        const [group] = resultGroups({ ...sales, commissionCount: 0, commissions: toCents(0), commissionContributions: toCents(0) }, labels);
        expect(group?.title).toBeUndefined();
        expect(keysOf(group ? [group] : [])).toEqual(keys);
    });
});
