import { describe, expect, it, vi } from 'vitest';

const speak = (locale: string) => vi.stubGlobal('document', { body: { dataset: { locale } } });
speak('en');

const { formatDate, formatDayMonth, formatDayRange, fromToday } = await import('./useDate.ts');

const lateNewYearsEveInParis = new Date('2026-12-31T23:30:00+01:00');

describe('business time zone', () => {
    it('counts days from today in Paris', () => {
        expect(fromToday('2027-01-01', lateNewYearsEveInParis)).toBe('tomorrow');
        expect(fromToday('2026-12-31', lateNewYearsEveInParis)).toBe('today');
    });
});

const written = (locale: string) => {
    speak(locale);
    const texts = [
        ...['01', '11', '21', '31'].map((day) => formatDayMonth(`2027-03-${day}`)),
        formatDate('2027-03-01'),
        formatDayRange('2027-03-01', '2027-03-03'),
        formatDayRange('2027-02-28', '2027-03-01'),
        formatDayRange('2027-03-01', '2027-04-01'),
    ];
    speak('en');

    return texts.map((text) => text.replace(/\s/g, ' '));
};

describe('first of a month', () => {
    it('reads « 1er » in French, and only the first', () => {
        expect(written('fr')).toEqual(['1er mars', '11 mars', '21 mars', '31 mars', '1er mars 2027', '1er–3 mars', '28 févr. – 1er mars', '1er mars – 1er avr.']);
    });

    it('stays as Intl writes it in English', () => {
        expect(written('en').join()).not.toMatch(/1er|1st/);
    });
});
