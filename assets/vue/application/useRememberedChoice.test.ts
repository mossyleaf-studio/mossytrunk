import { beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';

let workspace = 'Atelier Mousse';
vi.mock('../infrastructure/useSession.ts', () => ({ useSession: () => ({ workspace }) }));

const { useRememberedChoice } = await import('./useRememberedChoice.ts');

const entries = new Map<string, string>();
const fake = { getItem: (key: string) => entries.get(key) ?? null, setItem: (key: string, value: string) => entries.set(key, value), removeItem: (key: string) => entries.delete(key) };

beforeEach(() => {
    entries.clear();
    workspace = 'Atelier Mousse';
    vi.stubGlobal('localStorage', fake);
});

describe('remembered choice', () => {
    it('starts from the default and remembers a change', async () => {
        const choice = useRememberedChoice('recap', true);
        expect(choice.value).toBe(true);

        choice.value = false;
        await nextTick();
        expect(useRememberedChoice('recap', true).value).toBe(false);
    });

    it('reads a choice saved under the same key, in its workspace only', () => {
        entries.set('Atelier Mousse:recap', 'false');
        expect(useRememberedChoice('recap', true).value).toBe(false);

        workspace = 'Autre atelier';
        expect(useRememberedChoice('recap', true).value).toBe(true);
    });

    it('keeps working when the browser refuses storage', async () => {
        const refuse = () => { throw new Error('denied'); };
        vi.stubGlobal('localStorage', { getItem: refuse, setItem: refuse });
        const choice = useRememberedChoice('recap', true);

        choice.value = false;
        await nextTick();
        expect(choice.value).toBe(false);
    });
});
