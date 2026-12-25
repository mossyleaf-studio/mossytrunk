import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { Cents } from '../domain/cents.ts';
import { useCategories } from './useCategories.ts';
import { useCategoryWrites } from './useCategoryWrites.ts';

const server = vi.hoisted(() => ({ names: [] as string[], put: vi.fn(async () => {}), post: vi.fn(async () => ({ id: 'c2' })) }));

vi.mock('../infrastructure/useApi.ts', () => ({
    useApi: () => ({
        put: server.put,
        post: server.post,
        load: async (_: string, target: { value: unknown }) => {
            target.value = server.names.map((name) => ({ id: name, name, archived: false }));
        },
    }),
}));

const changes = { name: 'Print', color: '#000000', code: 'PR', variants: ['A4'], prefixesNames: true, archivedVariants: [], usualPrices: { A4: 1500 as Cents } };

beforeEach(() => {
    server.names = ['Print'];
});

describe('category update', () => {
    it('sends the usual prices', async () => {
        await useCategoryWrites().update('c1', changes);

        expect(server.put).toHaveBeenCalledWith('/api/categories/c1', changes);
    });
});

describe('a write on categories', () => {
    it('is followed by every list of the page', async () => {
        const list = useCategories();
        await list.load();
        server.names = ['Print', 'Carte'];

        const created = await useCategoryWrites().create(changes);

        expect(created).toEqual({ id: 'c2' });
        expect(list.categories.value.map((category) => category.name)).toEqual(['Print', 'Carte']);
        expect(list.activeCategories.value).toHaveLength(2);
    });

    it('never sends archived formats when it creates', async () => {
        await useCategoryWrites().create(changes);

        expect(server.post).toHaveBeenLastCalledWith('/api/categories', { name: 'Print', color: '#000000', code: 'PR', variants: ['A4'], prefixesNames: true, usualPrices: { A4: 1500 } });
    });
});
