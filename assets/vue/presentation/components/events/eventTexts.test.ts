import { describe, expect, it, vi } from 'vitest';

vi.mock('../../../i18n/locale.ts', () => ({ perLocale: (make: (locale: string) => unknown) => () => make('en') }));
vi.mock('../../../i18n/index.ts', () => ({ t: (key: string, params?: Record<string, string>) => [key, ...Object.values(params ?? {})].join(' ') }));

const { estimateText, eventMark, eventOptionLabel } = await import('./eventTexts.ts');

describe('eventMark', () => {
    it('marks every status but confirmed', () => {
        expect((['to_apply', 'applied', 'confirmed', 'refused', 'dropped'] as const).map((status) => eventMark(status))).toEqual([
            { text: 'planning.mark.unconfirmed', tone: 'warning' },
            { text: 'planning.mark.unconfirmed', tone: 'warning' },
            null,
            { text: 'planning.mark.refused', tone: 'danger' },
            { text: 'planning.mark.dropped', tone: 'danger' },
        ]);
    });

    it('reads an approximate month and the mark in an option, and calls its days an estimate', () => {
        const event = { name: 'Salon', startDate: '2027-07-01', endDate: '2027-07-31', status: 'applied' as const, approximate: true };
        expect(eventOptionLabel(event)).toBe('Salon · events.dates.approximate July 2027 · planning.mark.unconfirmed');
        expect([estimateText(true), estimateText(false)]).toEqual(['planning.mark.estimate', null]);
    });
});
