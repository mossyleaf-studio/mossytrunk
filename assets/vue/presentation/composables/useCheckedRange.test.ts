import { describe, expect, it } from 'vitest';
import { toggleIds } from './useCheckedRange.ts';

describe('toggleIds', () => {
    it('adds the listed ids and keeps the ones already ticked, hidden or not', () => {
        expect(toggleIds(['hidden', 'a'], ['a', 'b'], true)).toEqual(['hidden', 'a', 'b']);
    });

    it('removes the listed ids only', () => {
        expect(toggleIds(['hidden', 'a', 'b'], ['a', 'b'], false)).toEqual(['hidden']);
    });
});
