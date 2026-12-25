import { describe, expect, it, vi } from 'vitest';
import { addDays, daysBetween, localDay, nowForInput } from './days.ts';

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

    it('follows the clock when no date is given', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-03-29T23:30:00Z'));
        expect(localDay()).toBe('2026-03-30');
        vi.useRealTimers();
    });

    it('counts and adds calendar days across a change of clocks', () => {
        expect(daysBetween('2026-03-28', '2026-03-30')).toBe(2);
        expect(addDays('2026-12-31', 1)).toBe('2027-01-01');
    });
});
