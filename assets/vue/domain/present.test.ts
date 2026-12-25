import { describe, expect, it } from 'vitest';
import { present } from './present.ts';

describe('present', () => {
    it('gives back a value that is there, null and zero included', () => {
        expect([present(0), present(null), present('')]).toEqual([0, null, '']);
    });

    it('refuses a missing value', () => {
        expect(() => present([1][1])).toThrow(RangeError);
    });
});
