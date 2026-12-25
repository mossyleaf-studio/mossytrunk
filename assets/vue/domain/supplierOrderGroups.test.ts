import { describe, expect, it } from 'vitest';
import type { PriceGroup } from './supplierOrderGroups.ts';
import { balanceOf, effectivePrices, groupLines, moveLines, moveToNewGroup, removeLine, ungroup } from './supplierOrderGroups.ts';
import type { SupplierOrderFormLine } from './supplierOrder.ts';
import { fromCents, toCents, type Cents } from './cents.ts';

const cents = (value: number) => toCents(fromCents(value));

const line = (overrides: Partial<SupplierOrderFormLine> = {}): SupplierOrderFormLine => ({ productId: 'p', variant: null, label: 'P', quantity: 5, totalPrice: null, received: null, group: 'g', ...overrides });
const faune = (price: Cents | null = cents(10_000)): [PriceGroup] => [{ id: 'g', price }];
const five = (): [SupplierOrderFormLine, ...SupplierOrderFormLine[]] => [line({ productId: 'fox', quantity: 10 }), ...['a', 'b', 'c', 'd'].map((productId) => line({ productId }))];

describe('effectivePrices', () => {
    it('splits the group price between open lines in proportion to their quantities', () => {
        expect(effectivePrices(five(), faune())).toEqual([3333, 1667, 1667, 1667, 1666]);
    });

    it('lets the other lines share what a typed line leaves, and never rewrites it', () => {
        const lines = five();
        lines[0].totalPrice = cents(4000);
        expect(effectivePrices(lines, faune())).toEqual([4000, 1500, 1500, 1500, 1500]);
        lines[0].quantity = 12;
        expect(effectivePrices(lines, faune())).toEqual([4000, 1500, 1500, 1500, 1500]);
    });

    it('changes no typed line nor quantity when the group price changes', () => {
        const lines = five();
        lines[0].totalPrice = cents(4000);
        expect(effectivePrices(lines, faune(cents(8000)))).toEqual([4000, 1000, 1000, 1000, 1000]);
        expect(lines.map((l) => l.quantity)).toEqual([10, 5, 5, 5, 5]);
    });

    it('gives open lines nothing without a group price or when typed lines exceed it', () => {
        expect(effectivePrices(five(), faune(null))).toEqual([null, null, null, null, null]);
        const lines = five();
        lines[0].totalPrice = cents(20_000);
        expect(effectivePrices(lines, faune())).toEqual([20_000, null, null, null, null]);
    });

    it('keeps a typed zero and leaves ungrouped prices alone', () => {
        const lines = [line({ totalPrice: cents(0) }), line({ group: null, totalPrice: cents(700) }), line({ group: null })];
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
        const lines = [line({ totalPrice: cents(6000) }), line({ totalPrice: cents(4000) })];
        const balance = balanceOf({ ...group, price: price === null ? null : cents(price) }, lines, effectivePrices(lines, [{ ...group, price: price === null ? null : cents(price) }]));
        expect([balance.state, balance.gap]).toEqual([state, gap]);
    });

    it('is balanced when open lines absorb the rest', () => {
        const lines = five();
        expect(balanceOf(group, lines, effectivePrices(lines, [group])).state).toBe('balanced');
    });

    it('is over when typed lines exceed the price, whatever the open lines', () => {
        const lines = five();
        lines[0].totalPrice = cents(20_000);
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

    it('drops a group when its last line leaves and renumbers by position', () => {
        const grouped = { lines: [line({ group: 'a' }), line({ group: 'b' }), line({ group: null })], groups: [{ id: 'a', price: null }, { id: 'b', price: null }] };
        moveLines(grouped, [0], null);
        expect(grouped.groups.map((g) => g.id)).toEqual(['b']);
    });

    it('moves lines to a new group appended last, taking them out of their group and sorting the lines in display order', () => {
        const lines = [line({ productId: 'a', group: 'x' }), line({ productId: 'b', group: null }), line({ productId: 'c', group: 'x' }), line({ productId: 'd', group: null })];
        const grouped = { lines, groups: [{ id: 'x', price: null }] };
        const created = moveToNewGroup(grouped, [1, 3]);
        expect(grouped.groups.map((g) => g.id)).toEqual(['x', created.id]);
        expect(lines.map((l) => [l.productId, l.group])).toEqual([['a', 'x'], ['c', 'x'], ['b', created.id], ['d', created.id]]);
    });

    it('moves lines into an existing group and prunes the group they leave', () => {
        const lines = [line({ productId: 'a', group: 'x' }), line({ productId: 'b', group: 'y' }), line({ productId: 'c', group: null })];
        const grouped = { lines, groups: [{ id: 'x', price: null }, { id: 'y', price: null }] };
        moveLines(grouped, [0, 2], 'y');
        expect(grouped.groups.map((g) => g.id)).toEqual(['y']);
        expect(lines.map((l) => [l.productId, l.group])).toEqual([['a', 'y'], ['b', 'y'], ['c', 'y']]);
    });

    it('releases an open line without a price and keeps a typed one', () => {
        const lines = [line({ productId: 'a', totalPrice: cents(700) }), line({ productId: 'b' }), line({ productId: 'c', group: null, totalPrice: cents(5) })];
        const grouped = { lines, groups: faune() };
        moveLines(grouped, [0, 1], null);
        expect(grouped.groups).toEqual([]);
        expect(lines.map((l) => [l.productId, l.group, l.totalPrice])).toEqual([['a', null, 700], ['b', null, null], ['c', null, 5]]);
    });

    it('rebuilds the groups of a saved order in first-appearance order under safe fresh ids, with their lines fixed', () => {
        const saved = [line({ totalPrice: cents(600), group: 'Groupe 1' }), line({ totalPrice: cents(50), group: null }), line({ totalPrice: cents(400), group: 'a"b\\' }), line({ totalPrice: cents(100), group: 'Groupe 1' })];
        const { lines, groups } = groupLines(saved);
        expect(groups.map((g) => g.price)).toEqual([700, 400]);
        expect(groups.every((g) => /^[\w-]+$/.test(g.id))).toBe(true);
        expect(lines.map((l) => l.group)).toEqual([groups[0]?.id, null, groups[1]?.id, groups[0]?.id]);
    });

    it('leaves the lines in display order when a group that is not last is undone', () => {
        const lines = [line({ productId: 'a', group: 'x' }), line({ productId: 'b', group: 'y' }), line({ productId: 'c', group: null })];
        const grouped = { lines, groups: [{ id: 'x', price: null }, { id: 'y', price: null }] };
        ungroup(grouped, 'x');
        expect(lines.map((l) => [l.productId, l.group])).toEqual([['b', 'y'], ['a', null], ['c', null]]);
    });
});
