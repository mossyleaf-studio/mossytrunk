import { describe, expect, it } from 'vitest';
import { canRelease, itemsOf, joinableGroups, looseIndices, pickedIndices } from './supplierOrderSelection.ts';

const line = (productId: string, group: string | null = null, quantity: number | null = 2) => ({ productId, variant: null, quantity, totalPrice: null, group });
const groups = [{ id: 'g', price: null }, { id: 'h', price: null }];

describe('grouped lines selection', () => {
    it('offers nothing when nothing is ticked', () => {
        const lines = [line('a', 'g'), line('b')];
        const picked = pickedIndices(lines, []);

        expect(picked).toEqual([]);
        expect(joinableGroups(lines, groups, picked)).toEqual([]);
        expect(canRelease(lines, picked)).toBe(false);
    });

    it('offers both groups and the release for lines ticked in two groups', () => {
        const lines = [line('a', 'g'), line('b', 'h'), line('c')];
        const picked = pickedIndices(lines, ['a|', 'b|']);

        expect(picked).toEqual([0, 1]);
        expect(joinableGroups(lines, groups, picked)).toEqual(groups);
        expect(canRelease(lines, picked)).toBe(true);
        expect(looseIndices(lines)).toEqual([2]);
    });

    it('does not offer the only group when every ticked line is already in it', () => {
        const lines = [line('a', 'g'), line('b', 'g')];

        expect(joinableGroups(lines, groups.slice(0, 1), [0, 1])).toEqual([]);
    });

    it('counts an empty quantity as no item', () => {
        expect(itemsOf([line('a', 'g', null), line('b', 'g', 3), line('c')], 'g')).toBe(3);
    });
});
