import { describe, expect, it } from 'vitest';
import { isToLink } from './serviceImport.ts';

const component = { productId: 'p', name: 'Mug', variant: null, quantity: 1 };

describe('isToLink', () => {
    it.each([
        ['an item with no component', [], false, true],
        ['a linked item', [component], false, false],
        ['an item outside the catalogue', [], true, false],
    ])('%s', (_, components, outsideCatalogue, toLink) => {
        expect(isToLink({ components, outsideCatalogue })).toBe(toLink);
    });
});
