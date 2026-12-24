import { beforeEach, describe, expect, it, vi } from 'vitest';

let workspace: string | undefined;
vi.mock('./useSession.ts', () => ({ useSession: () => (workspace ? { workspace } : null) }));

const { readStored, writeStored } = await import('./storage.ts');

const entries = new Map<string, string>();
const fake = { getItem: (key: string) => entries.get(key) ?? null, setItem: (key: string, value: string) => entries.set(key, value), removeItem: (key: string) => entries.delete(key) };
vi.stubGlobal('localStorage', fake);
vi.stubGlobal('sessionStorage', { ...fake, getItem: () => '"session"' });

beforeEach(() => {
    entries.clear();
    workspace = 'Atelier Mousse';
});

describe('storage', () => {
    it('keeps an entry per workspace', () => {
        writeStored('localStorage', 'draft', { a: 1 });
        expect(readStored('localStorage', 'draft', null)).toEqual({ a: 1 });

        workspace = 'Autre atelier';
        expect(readStored('localStorage', 'draft', null)).toBeNull();
    });

    it('removes an entry written as null', () => {
        writeStored('localStorage', 'draft', { a: 1 });
        writeStored('localStorage', 'draft', null);
        expect(readStored('localStorage', 'draft', 'none')).toBe('none');
    });

    it('picks the session store by kind', () => {
        expect(readStored('sessionStorage', 'x', null)).toBe('session');
    });

    it('falls back when the store throws', () => {
        vi.stubGlobal('localStorage', { getItem: () => { throw new Error('denied'); } });
        expect(readStored('localStorage', 'draft', 'fallback')).toBe('fallback');
        vi.stubGlobal('localStorage', fake);
    });
});
