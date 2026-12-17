import { describe, expect, it, vi } from 'vitest';

vi.stubGlobal('document', { body: { dataset: { locale: 'en' } } });

const { fromToday, localDay, nowForInput } = await import('./useDate.js');

const lateNewYearsEveInParis = new Date('2026-12-31T23:30:00+01:00');
const earlyInParisStillYesterdayInNewYork = new Date('2026-07-01T00:30:00+02:00');

describe('business time zone', () => {
    it('reads the day in Paris', () => {
        expect(localDay(lateNewYearsEveInParis)).toBe('2026-12-31');
        expect(localDay(earlyInParisStillYesterdayInNewYork)).toBe('2026-07-01');
    });

    it('reads the time of an input in Paris, summer and winter', () => {
        expect(nowForInput(lateNewYearsEveInParis)).toBe('2026-12-31T23:30');
        expect(nowForInput(earlyInParisStillYesterdayInNewYork)).toBe('2026-07-01T00:30');
    });

    it('counts days from today in Paris', () => {
        expect(fromToday('2027-01-01', lateNewYearsEveInParis)).toBe('tomorrow');
        expect(fromToday('2026-12-31', lateNewYearsEveInParis)).toBe('today');
    });

    it('follows the clock when no date is given', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-03-29T23:30:00Z'));
        expect(localDay()).toBe('2026-03-30');
        vi.useRealTimers();
    });
});
