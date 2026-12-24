import { describe, expect, it, vi } from 'vitest';

vi.stubGlobal('document', { body: { dataset: { locale: 'en' } } });

const { fromToday } = await import('./useDate.ts');

const lateNewYearsEveInParis = new Date('2026-12-31T23:30:00+01:00');

describe('business time zone', () => {
    it('counts days from today in Paris', () => {
        expect(fromToday('2027-01-01', lateNewYearsEveInParis)).toBe('tomorrow');
        expect(fromToday('2026-12-31', lateNewYearsEveInParis)).toBe('today');
    });
});
