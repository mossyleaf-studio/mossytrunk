import { describe, expect, it } from 'vitest';
import { unbroken } from './unbroken.ts';

describe('unbroken', () => {
    it('holds only for a run of twenty characters without a space', () => {
        expect(unbroken('a'.repeat(20))).toBe(true);
        expect(unbroken(`${'a'.repeat(19)} a`)).toBe(false);
        expect(unbroken(null)).toBe(false);
    });
});
