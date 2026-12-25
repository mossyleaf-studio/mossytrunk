import { describe, expect, it } from 'vitest';
import { activeOf, articlesOf, suppliesOf } from './product.ts';

describe('derived lists', () => {
    it('keeps active articles apart from supplies', () => {
        const products = [
            { id: 'a', kind: 'article', archived: false },
            { id: 'b', kind: 'article', archived: true },
            { id: 'c', kind: 'supply', archived: false },
        ];
        const ids = (listed: { id: string }[]) => listed.map((product) => product.id);

        expect(ids(activeOf(articlesOf(products)))).toEqual(['a']);
        expect(ids(activeOf(suppliesOf(products)))).toEqual(['c']);
        expect(ids(activeOf(products))).toEqual(['a', 'c']);
    });
});
