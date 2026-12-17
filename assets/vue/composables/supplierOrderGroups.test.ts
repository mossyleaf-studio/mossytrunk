import { describe, expect, it } from 'vitest';
import type { PriceGroup } from './supplierOrderGroups.ts';
import { addLines, assignLine, balanceOf, effectivePrices, groupLines, moveToNewGroup, removeLine, ungroup } from './supplierOrderGroups.ts';
import type { SupplierOrderFormLine } from './supplierOrderPayload.ts';

const line = (overrides: Partial<SupplierOrderFormLine> = {}): SupplierOrderFormLine => ({ productId: 'p', variant: null, label: 'P', quantity: 5, totalPrice: null, received: null, group: 'g', ...overrides });
const faune = (price: number | null = 10_000): PriceGroup[] => [{ id: 'g', name: 'Faune', price }];
const five = () => [line({ productId: 'fox', quantity: 10 }), ...['a', 'b', 'c', 'd'].map((productId) => line({ productId }))];

describe('effectivePrices', () => {
    it('splits the group price between open lines in proportion to their quantities', () => {
        expect(effectivePrices(five(), faune())).toEqual([3333, 1667, 1667, 1667, 1666]);
    });

    it('lets the other lines share what a typed line leaves, and never rewrites it', () => {
        const lines = five();
        lines[0].totalPrice = 4000;
        expect(effectivePrices(lines, faune())).toEqual([4000, 1500, 1500, 1500, 1500]);
        lines[0].quantity = 12;
        expect(effectivePrices(lines, faune())).toEqual([4000, 1500, 1500, 1500, 1500]);
    });

    it('changes no typed line nor quantity when the group price changes', () => {
        const lines = five();
        lines[0].totalPrice = 4000;
        expect(effectivePrices(lines, faune(8000))).toEqual([4000, 1000, 1000, 1000, 1000]);
        expect(lines.map((l) => l.quantity)).toEqual([10, 5, 5, 5, 5]);
    });

    it('gives open lines nothing without a group price or when typed lines exceed it', () => {
        expect(effectivePrices(five(), faune(null))).toEqual([null, null, null, null, null]);
        const lines = five();
        lines[0].totalPrice = 20_000;
        expect(effectivePrices(lines, faune())).toEqual([20_000, null, null, null, null]);
    });

    it('keeps a typed zero and leaves ungrouped prices alone', () => {
        const lines = [line({ totalPrice: 0 }), line({ group: null, totalPrice: 700 }), line({ group: null })];
        expect(effectivePrices(lines, faune())).toEqual([0, 700, null]);
    });
});

describe('balanceOf', () => {
    const [group] = faune();

    it.each([
        [null, 'empty', 0],
        [10_000, 'balanced', 0],
        [12_000, 'missing', 2000],
        [8000, 'over', -2000],
    ])('group price %s is %s', (price, state, gap) => {
        const lines = [line({ totalPrice: 6000 }), line({ totalPrice: 4000 })];
        const balance = balanceOf({ ...group, price }, lines, effectivePrices(lines, [{ ...group, price }]));
        expect([balance.state, balance.gap]).toEqual([state, gap]);
    });

    it('is balanced when open lines absorb the rest', () => {
        const lines = five();
        expect(balanceOf(group, lines, effectivePrices(lines, [group])).state).toBe('balanced');
    });

    it('is over when typed lines exceed the price, whatever the open lines', () => {
        const lines = five();
        lines[0].totalPrice = 20_000;
        expect(balanceOf(group, lines, effectivePrices(lines, [group])).state).toBe('over');
    });
});

describe('grouping helpers', () => {
    it('ungroups keeping what each line showed', () => {
        const lines = five();
        const grouped = { lines, groups: faune() };
        ungroup(grouped, 'g');
        expect(grouped.groups).toEqual([]);
        expect(lines.map((l) => [l.group, l.totalPrice])).toEqual([[null, 3333], [null, 1667], [null, 1667], [null, 1667], [null, 1666]]);
    });

    it('leaves open lines empty when nothing could be shown', () => {
        const grouped = { lines: five(), groups: faune(null) };
        ungroup(grouped, 'g');
        expect(grouped.lines.every((l) => l.totalPrice === null)).toBe(true);
    });

    it('removes the group with its last line', () => {
        const grouped = { lines: [line()], groups: faune() };
        removeLine(grouped, 0);
        expect(grouped).toEqual({ lines: [], groups: [] });
    });

    it('drops a group when its last line leaves', () => {
        const grouped = { lines: [line(), line({ group: null })], groups: faune() };
        assignLine(grouped, 0, null);
        expect(grouped.groups).toEqual([]);
    });

    it('moves a line to a new group with the first free default name', () => {
        const grouped = { lines: [line({ group: null })], groups: [{ id: 'x', name: 'groupe 1', price: null }] };
        const created = moveToNewGroup(grouped, 0, (n) => `Groupe ${n}`);
        expect([created.name, created.price, grouped.lines[0].group]).toEqual(['Groupe 2', null, created.id]);
    });

    it('rebuilds the groups of a saved order with their lines fixed', () => {
        const saved = [{ ...line({ totalPrice: 600 }), group: 'Faune' }, { ...line({ totalPrice: 400 }), group: ' faune ' }, { ...line({ totalPrice: 50 }), group: null }];
        const { lines, groups } = groupLines(saved);
        expect(groups.map(({ name, price }) => [name, price])).toEqual([['Faune', 1000]]);
        expect(lines.map((l) => l.group)).toEqual([groups[0].id, groups[0].id, null]);
    });

    it('caps a group name at 100 characters and reuses it on the next add', () => {
        const grouped = { lines: [], groups: [] } as { lines: SupplierOrderFormLine[]; groups: PriceGroup[] };
        const added = [{ productId: 'a', variant: null, label: 'A', quantity: 1 }, { productId: 'b', variant: null, label: 'B', quantity: 1 }];
        addLines(grouped, added, 'x'.repeat(150), false);
        addLines(grouped, [{ productId: 'c', variant: null, label: 'C', quantity: 1 }, { productId: 'd', variant: null, label: 'D', quantity: 1 }], 'x'.repeat(150), false);
        expect(grouped.groups.map((g) => g.name.length)).toEqual([100]);
        expect(grouped.lines).toHaveLength(4);
    });
});
