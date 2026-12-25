import { describe, expect, it } from 'vitest';
import type { PriceGroup } from './supplierOrderGroups.ts';
import { addLines, validate } from './supplierOrderGroups.ts';
import type { SupplierOrderFormLine } from './supplierOrder.ts';
import { fromCents, toCents, type Cents } from './cents.ts';

const cents = (value: number) => toCents(fromCents(value));

const line = (overrides: Partial<SupplierOrderFormLine> = {}): SupplierOrderFormLine => ({ productId: 'p', variant: null, label: 'P', quantity: 5, totalPrice: null, received: null, group: 'g', ...overrides });
const faune = (price: Cents | null = cents(10_000)): PriceGroup[] => [{ id: 'g', price }];
const five = () => [line({ productId: 'fox', quantity: 10 }), ...['a', 'b', 'c', 'd'].map((productId) => line({ productId }))];
const messages = { linePrice: 'line', groupPrice: 'price', form: 'form' };

describe('addLines', () => {
    const item = (productId: string) => ({ productId, variant: null, label: productId, quantity: 3 });
    const first = item('a');
    const added = [first, item('b')];

    it('adds priceless lines in a new group from two lines up, and a second add makes another group', () => {
        const grouped: { lines: SupplierOrderFormLine[]; groups: PriceGroup[] } = { lines: [], groups: [] };
        addLines(grouped, added, true, false);
        addLines(grouped, [{ ...first, productId: 'c' }, { ...first, productId: 'd' }], true, false);
        expect(grouped.groups).toHaveLength(2);
        expect(grouped.lines.map((l: SupplierOrderFormLine) => [l.productId, l.totalPrice, l.group])).toEqual([
            ['a', null, grouped.groups[0]?.id], ['b', null, grouped.groups[0]?.id], ['c', null, grouped.groups[1]?.id], ['d', null, grouped.groups[1]?.id],
        ]);
    });

    it('puts the lines added after a group before nothing but the loose lines', () => {
        const grouped: { lines: SupplierOrderFormLine[]; groups: PriceGroup[] } = { lines: [line({ productId: 'z', group: null, totalPrice: cents(1) })], groups: [] };
        addLines(grouped, added, true, false);
        expect(grouped.lines.map((l: SupplierOrderFormLine) => l.productId)).toEqual(['a', 'b', 'z']);
    });

    it('leaves a single line ungrouped and only adds the quantity of a line already there', () => {
        const grouped: { lines: SupplierOrderFormLine[]; groups: PriceGroup[] } = { lines: [line({ productId: 'a', group: null, totalPrice: cents(900), quantity: 2, received: 2 })], groups: [] };
        addLines(grouped, [first], true, true);
        expect(grouped.groups).toEqual([]);
        expect(grouped.lines).toHaveLength(1);
        expect(grouped.lines[0]).toMatchObject({ quantity: 5, received: 5, totalPrice: cents(900), group: null });
    });

    it('leaves lines ungrouped when asked not to group, and creates no group when every line was already in the order', () => {
        const grouped = { lines: [] as SupplierOrderFormLine[], groups: [] as PriceGroup[] };
        addLines(grouped, added, false, false);
        expect(grouped.groups).toEqual([]);
        const existing = { lines: added.map((a) => line({ ...a, group: null })), groups: [] as PriceGroup[] };
        addLines(existing, added, true, false);
        expect(existing.groups).toEqual([]);
    });
});

describe('validate', () => {
    it('accepts balanced groups and priced ungrouped lines', () => {
        expect(validate({ lines: [...five(), line({ group: null, totalPrice: cents(0) })], groups: faune() }, messages)).toEqual({});
    });

    it('flags an ungrouped line without price', () => {
        expect(validate({ lines: [line({ group: null })], groups: [] }, messages)).toMatchObject({ 'lines[0].totalPrice': 'line', form: 'form' });
    });

    it('flags unpriced and unbalanced groups, and never a name', () => {
        const groups = [{ id: 'b', price: null }, { id: 'd', price: cents(500) }];
        const lines = ['b', 'd'].map((group) => line({ group, totalPrice: cents(100) }));
        expect(validate({ lines, groups }, messages)).toEqual({
            'groups.b.price': 'price',
            'groups.d.balance': 'form',
            form: 'form',
        });
    });
});
