import { describe, expect, it } from 'vitest';
import type { PriceGroup } from './supplierOrderGroups.ts';
import { addLines, validate } from './supplierOrderGroups.ts';
import type { SupplierOrderFormLine } from './supplierOrderPayload.ts';

const line = (overrides: Partial<SupplierOrderFormLine> = {}): SupplierOrderFormLine => ({ productId: 'p', variant: null, label: 'P', quantity: 5, totalPrice: null, received: null, group: 'g', ...overrides });
const faune = (price: number | null = 10_000): PriceGroup[] => [{ id: 'g', name: 'Faune', price }];
const five = () => [line({ productId: 'fox', quantity: 10 }), ...['a', 'b', 'c', 'd'].map((productId) => line({ productId }))];
const messages = { linePrice: 'line', groupName: 'name', duplicateName: 'dup', groupPrice: 'price', form: 'form' };

describe('addLines', () => {
    const added = ['a', 'b'].map((productId) => ({ productId, variant: null, label: productId, quantity: 3 }));

    it('adds priceless lines, grouped from two lines up and joining a group of the same name', () => {
        const grouped = { lines: [], groups: [] as PriceGroup[] };
        addLines(grouped, added, 'Stickers', false);
        addLines(grouped, [{ ...added[0], productId: 'c' }, { ...added[0], productId: 'd' }], ' stickers', false);
        expect(grouped.groups).toHaveLength(1);
        expect(grouped.lines.map((l: SupplierOrderFormLine) => [l.totalPrice, l.group])).toEqual(Array(4).fill([null, grouped.groups[0].id]));
    });

    it('leaves a single line ungrouped and only adds the quantity of a line already there', () => {
        const grouped = { lines: [line({ productId: 'a', group: null, totalPrice: 900, quantity: 2, received: 2 })], groups: [] as PriceGroup[] };
        addLines(grouped, [added[0]], 'Stickers', true);
        expect(grouped.groups).toEqual([]);
        expect(grouped.lines).toHaveLength(1);
        expect(grouped.lines[0]).toMatchObject({ quantity: 5, received: 5, totalPrice: 900, group: null });
    });

    it('creates no group when every line was already in the order', () => {
        const grouped = { lines: added.map((a) => line({ ...a, group: null })), groups: [] as PriceGroup[] };
        addLines(grouped, added, 'Stickers', false);
        expect(grouped.groups).toEqual([]);
    });
});

describe('validate', () => {
    it('accepts balanced groups and priced ungrouped lines', () => {
        expect(validate({ lines: [...five(), line({ group: null, totalPrice: 0 })], groups: faune() }, messages)).toEqual({});
    });

    it('flags an ungrouped line without price', () => {
        expect(validate({ lines: [line({ group: null })], groups: [] }, messages)).toMatchObject({ 'lines[0].totalPrice': 'line', form: 'form' });
    });

    it('flags unnamed, duplicate, unpriced and unbalanced groups', () => {
        const groups = [{ id: 'a', name: ' ', price: 100 }, { id: 'b', name: 'Faune', price: null }, { id: 'c', name: 'faune', price: 100 }, { id: 'd', name: 'Autre', price: 500 }];
        const lines = ['a', 'b', 'c', 'd'].map((group) => line({ group, totalPrice: 100 }));
        expect(validate({ lines, groups }, messages)).toEqual({
            'groups.a.name': 'name',
            'groups.b.price': 'price',
            'groups.c.name': 'dup',
            'groups.d.balance': 'form',
            form: 'form',
        });
    });
});
