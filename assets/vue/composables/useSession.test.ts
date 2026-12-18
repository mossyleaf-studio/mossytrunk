import { beforeEach, describe, expect, it, vi } from 'vitest';

let element: { textContent: string } | null;
vi.stubGlobal('document', { getElementById: () => element });

const { useSession } = await import('./useSession.ts');

beforeEach(() => {
    element = { textContent: '{"workspace":"Atelier"}' };
});

describe('useSession', () => {
    it('is null without the session element', () => {
        element = null;
        expect(useSession()).toBeNull();
    });

    it('parses the element once while its content stays the same', () => {
        const parse = vi.spyOn(JSON, 'parse');
        const first = useSession();
        const calls = parse.mock.calls.length;

        expect(useSession()).toBe(first);
        expect(parse.mock.calls.length).toBe(calls);
        parse.mockRestore();
    });

    it('reads the new content when the element changes', () => {
        useSession();
        element = { textContent: '{"workspace":"Autre"}' };

        expect(useSession()).toEqual({ workspace: 'Autre' });
    });
});
