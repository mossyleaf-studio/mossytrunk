import { describe, expect, it } from 'vitest';
import { exportPeriods } from './exportPeriods.js';

describe('exportPeriods', () => {
    it('gives last month, last quarter and this year from today', () => {
        expect(exportPeriods('2026-05-17')).toEqual({
            lastMonth: { from: '2026-04-01', to: '2026-04-30' },
            lastQuarter: { from: '2026-01-01', to: '2026-03-31' },
            thisYear: { from: '2026-01-01', to: '2026-05-17' },
        });
    });

    it('goes back over the year start in January', () => {
        const { lastMonth, lastQuarter } = exportPeriods('2027-01-02');
        expect(lastMonth).toEqual({ from: '2026-12-01', to: '2026-12-31' });
        expect(lastQuarter).toEqual({ from: '2026-10-01', to: '2026-12-31' });
    });

    it('ends February on its last day in a leap year', () => {
        expect(exportPeriods('2028-03-10').lastMonth).toEqual({ from: '2028-02-01', to: '2028-02-29' });
    });
});
