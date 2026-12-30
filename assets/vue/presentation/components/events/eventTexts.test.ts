import { describe, expect, it, vi } from 'vitest';

const used = vi.hoisted(() => ({ locale: 'en' }));
vi.mock('../../../i18n/locale.ts', () => ({ intlLocale: () => used.locale, perLocale: (make: (locale: string) => unknown) => () => make(used.locale) }));
vi.mock('../../../i18n/index.ts', () => ({ t: (key: string, params?: Record<string, string>) => [key, ...Object.values(params ?? {})].join(' ') }));

const { closingNoteOf, estimateText, eventMark, eventOptionLabel, shortReading } = await import('./eventTexts.ts');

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

describe('shortReading', () => {
    it('names the day without its year when near, and counts the days left', () => {
        expect(shortReading({ kind: 'sent', day: '2026-11-22' }, '2026-12-01')).toBe('events.reading.sent Nov 22');
        expect(shortReading({ kind: 'opens', day: '2028-03-01' }, '2026-12-01')).toBe('events.reading.opens Mar 1, 2028');
        expect([0, 1, 2].map((days) => shortReading({ kind: 'daysLeft', days }, '2026-12-01'))).toEqual(['events.reading.lastDay', 'events.reading.tomorrow', 'events.reading.daysLeft 2']);
        expect(shortReading({ kind: 'none' }, '2026-12-01')).toBe('—');
    });

    it('writes the first of a month « 1er » in French', () => {
        used.locale = 'fr';
        expect(shortReading({ kind: 'opens', day: '2027-03-01' }, '2026-12-01')).toBe('events.reading.opens 1er mars');
        used.locale = 'en';
    });
});

describe('closingNoteOf', () => {
    const event = {
        id: 'a', name: 'A', location: 'Lyon', startDate: '2027-07-10', endDate: '2027-07-12', status: 'to_apply' as const, approximate: false, opensOn: null, closing: 'day' as const, closesOn: '2026-12-01', timing: 'upcoming' as const, priority: 0, sentOn: null,
    };

    it.each([
        ['2026-12-01', { text: 'today', tone: 'danger' }],
        ['2026-12-02', { text: 'tomorrow', tone: 'danger' }],
        ['2026-12-15', { text: 'in 14 days', tone: 'danger' }],
        ['2026-12-16', { text: 'in 15 days', tone: 'muted' }],
        ['2026-11-30', { text: 'events.reading.closed', tone: 'muted' }],
    ])('reads a closing on %s', (closesOn, note) => {
        expect(closingNoteOf({ ...event, closesOn }, '2026-12-01')).toEqual(note);
    });

    it('says nothing under an application already sent', () => {
        expect(closingNoteOf({ ...event, status: 'applied' }, '2026-12-01')).toBeNull();
    });
});
