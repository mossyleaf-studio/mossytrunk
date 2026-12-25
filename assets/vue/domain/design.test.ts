import { describe, expect, it } from 'vitest';
import type { Cents } from './cents.ts';
import { categoriesToDecline, hasProducts, isValidated, offeredVariants, pendingRenditions, type Design, type Rendition } from './design.ts';
import type { Category } from './product.ts';

const category = (id: string) => ({ id, name: id }) as Category;
const rendition = (categoryId: string, productId: string | null): Rendition => ({
    id: `r-${categoryId}`,
    category: { id: categoryId, name: categoryId, prefixesNames: false },
    productName: 'Aurore',
    displayName: 'Aurore',
    sellingPrice: 500 as Cents,
    formats: [],
    productId,
});
const design = (overrides: Partial<Design> = {}): Design => ({
    id: 'd1',
    name: 'Aurore',
    notes: null,
    status: 'in_progress',
    current: true,
    readyToValidate: false,
    collection: null,
    validatedAt: null,
    variants: [],
    archivedVariants: [],
    renditions: [],
    ...overrides,
});
const categories = [category('print'), category('card')];

describe('a design not loaded yet', () => {
    it('has nothing to produce or to offer, and no category is taken', () => {
        expect(pendingRenditions(null)).toEqual([]);
        expect(hasProducts(null)).toBe(false);
        expect(offeredVariants(null)).toEqual([]);
        expect(isValidated(null)).toBe(false);
        expect(categoriesToDecline(null, categories)).toEqual(categories);
    });
});

describe('a design without renditions', () => {
    it('has nothing to produce and can be declined on every category', () => {
        expect(pendingRenditions(design())).toEqual([]);
        expect(hasProducts(design())).toBe(false);
        expect(categoriesToDecline(design(), categories)).toEqual(categories);
    });
});

describe('renditions', () => {
    it('are left to produce until they are products', () => {
        const mixed = design({ renditions: [rendition('print', 'p1'), rendition('card', null)] });

        expect(pendingRenditions(mixed).map(({ id }) => id)).toEqual(['r-card']);
        expect(hasProducts(mixed)).toBe(true);
    });

    it('leave nothing to produce once they are all products', () => {
        const produced = design({ status: 'validated', renditions: [rendition('print', 'p1')] });

        expect(pendingRenditions(produced)).toEqual([]);
        expect(hasProducts(produced)).toBe(true);
        expect(isValidated(produced)).toBe(true);
    });

    it('take their category out of those left to decline', () => {
        expect(categoriesToDecline(design({ renditions: [rendition('print', null)] }), categories)).toEqual([category('card')]);
    });
});

describe('offeredVariants', () => {
    it('leaves the archived variants out', () => {
        expect(offeredVariants(design({ variants: ['vert', 'rouge'], archivedVariants: ['vert'] }))).toEqual(['rouge']);
    });
});
