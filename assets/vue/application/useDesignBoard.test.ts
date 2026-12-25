import { describe, expect, it, vi } from 'vitest';

const calls: string[] = [];

vi.mock('../infrastructure/useApi.ts', () => ({
    useApi: () => ({
        post: async (url: string, body: unknown) => {
            calls.push(`POST ${url} ${JSON.stringify(body)}`);
            return { id: 'c1' };
        },
        load: async (url: string) => {
            calls.push(`load ${url}`);
        },
    }),
}));

const { useDesignBoard } = await import('./useDesignBoard.ts');

describe('startCollection', () => {
    it('creates the collection, reloads the board and gives back the new one', async () => {
        expect(await useDesignBoard().startCollection('Sous-bois')).toEqual({ id: 'c1' });
        expect(calls).toEqual(['POST /api/design-collections {"name":"Sous-bois"}', 'load /api/designs']);
    });
});
