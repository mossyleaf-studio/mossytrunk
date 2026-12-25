import { describe, expect, it } from 'vitest';
import { plannedDays } from './commissionWork.ts';

describe('plannedDays', () => {
    it('adds the margin, rounds down to a whole day and never goes below the estimate', () => {
        expect([0.5, 1, 1.5, 2, 3, 5, 10].map((days) => plannedDays(days, 40))).toEqual([0.5, 1, 2, 2, 4, 7, 14]);
        expect([0.5, 1, 1.5, 2, 3, 5, 10].map((days) => plannedDays(days, 0))).toEqual([0.5, 1, 1.5, 2, 3, 5, 10]);
    });
});
