import { describe, expect, it } from 'vitest';
import { allVariantsOf, newCategory, variantsOf } from './category.ts';
import type { Category } from './product.ts';

const print: Category = { id: 't1', name: 'Print', code: 'PR', color: '#000000', variants: ['A5', 'A4'], prefixesNames: true, archivedVariants: ['A5'], archived: false, usualPrices: {} };

describe('the formats of a category', () => {
    it('offers those that are not archived', () => {
        expect(variantsOf([print], 't1')).toEqual(['A4']);
    });

    it('knows the archived ones too', () => {
        expect(allVariantsOf([print], 't1')).toEqual(['A5', 'A4']);
    });

    it.each(['unknown', '', null, undefined])('has none for %s', (categoryId) => {
        expect(variantsOf([print], categoryId)).toEqual([]);
        expect(allVariantsOf([print], categoryId)).toEqual([]);
    });
});

describe('a category created from a name', () => {
    it('leaves the code to the server and has no format nor usual price', () => {
        expect(newCategory('Print', '#000000')).toEqual({ name: 'Print', color: '#000000', code: null, variants: [], prefixesNames: true, usualPrices: {} });
    });
});
