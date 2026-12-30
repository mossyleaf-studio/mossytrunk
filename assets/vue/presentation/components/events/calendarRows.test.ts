import { describe, expect, it, vi } from 'vitest';
import { rowOf } from './calendarRows.ts';
import { t } from '../../../i18n/index.ts';
import { periodOf } from '../../../domain/eventCalendar.ts';
import type { UnconfirmedEvent } from '../../../domain/eventApplication.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (...args: unknown[]) => JSON.stringify(args) }));
vi.mock('../../../i18n/useDate.ts', () => ({ capitalize: (text: string) => text, formatDayMonth: (day: string) => day, formatNearDay: (day: string) => `near ${day}`, formatDayRange: (from: string, to: string) => `${from} ${to}`, formatMonthName: (day: string) => day, fromToday: (day: string) => `from ${day}`,  formatDate: (day: string) => day, formatDateSpan: (from: string, to: string) => `${from} ${to}`, formatLongMonth: (month: string) => month, formatMonth: (month: string) => month }));

const TODAY = '2026-12-28';
const PERIOD = periodOf('2026-12');

const event = (over: Partial<UnconfirmedEvent> = {}): UnconfirmedEvent => ({
    id: 'a', name: 'A', location: 'Lyon', startDate: '2027-07-10', endDate: '2027-07-12', status: 'to_apply', approximate: false, opensOn: null, closing: 'not_announced', closesOn: null, timing: 'upcoming', priority: 0, sentOn: null, ...over,
});
const row = (over: Partial<UnconfirmedEvent> = {}, others: UnconfirmedEvent[] = []) => rowOf(event(over), [event(over), ...others], PERIOD, TODAY);

describe('calendar row', () => {
    it.each([
        ['both ends', { opensOn: '2027-01-01', closing: 'day', closesOn: '2027-01-31' }, 'application', 31, 31],
        ['until the event', { opensOn: '2027-07-01', closing: 'until_event' }, 'until', 212, 9],
        ['opening only', { opensOn: '2027-01-01' }, 'opening', 31, 46],
        ['closing only', { closing: 'day', closesOn: '2027-03-01' }, 'closing', 45, 46],
    ] as const)('draws an application with %s', (_, over, kind, from, span) => {
        expect(row(over).marks[0]).toMatchObject({ kind, from, span, grey: false });
    });

    it('draws no application without a day, greys a sent one and tells the event marks apart', () => {
        expect(row().marks.map((mark) => mark.kind)).toEqual(['days']);
        expect(row({ status: 'confirmed' }).marks[0]?.kind).toBe('confirmed');
        expect(row({ status: 'applied', opensOn: '2027-01-01' }).marks[0]?.grey).toBe(true);
        expect(row({ approximate: true, startDate: '2027-07-01', endDate: '2027-07-31' }).marks[0]).toMatchObject({ kind: 'approximate', span: 31 });
    });

    it('writes the closing day and the dates, only when they are in the period', () => {
        expect(row({ closing: 'day', closesOn: '2026-12-20' }).texts.map((text) => [text.text, text.shown])).toEqual([['2027-07-10 2027-07-12', true], ['2026-12-20', true]]);
        expect(row({ closing: 'day', closesOn: '2026-11-20' }).texts[1]?.shown).toBe(false);
    });

    it.each([
        ['2026-11-30', false],
        ['2026-12-01', true],
        ['2027-11-30', true],
        ['2027-12-01', false],
    ])('shows a one-day event on %s: %s', (day, shown) => {
        expect(row({ startDate: day, endDate: day }).marks[0]?.shown).toBe(shown);
    });

    it('reads the last day, one day left, a waiting answer or how far a confirmed event is', () => {
        expect(row({ closing: 'day', closesOn: TODAY }).reading).toBe(t('events.calendar.reading.lastDay'));
        expect(row({ closing: 'day', closesOn: '2026-12-29' }).reading).toBe(t('events.calendar.reading.daysLeft', { n: 1 }, 1));
        expect(row({ status: 'applied' }).reading).toBe(t('events.calendar.reading.waiting'));
        expect(row({ status: 'applied', sentOn: '2026-11-22' }).reading).toBe(t('events.calendar.reading.sent', { day: 'near 2026-11-22' }));
        expect(row({ status: 'confirmed' }).reading).toBe('from 2027-07-10');
        expect(row({ status: 'confirmed', startDate: TODAY }).reading).toBe(t('events.list.ongoing'));
        expect(row({ status: 'confirmed', startDate: '2026-12-01', endDate: '2026-12-02' }).reading).toBe('from 2026-12-02');
    });

    it('gives the opening day of the reading without its year when near', () => {
        expect(row({ opensOn: '2027-03-01' }).reading).toBe(t('events.calendar.reading.opens', { day: 'near 2027-03-01' }));
    });

    it('greys the day beside a grey bar only', () => {
        const over = { closing: 'day', closesOn: '2027-03-01' } as const;

        expect(row(over).texts.map((text) => text.grey)).toEqual([false, false]);
        expect(row({ ...over, status: 'applied' }).texts.map((text) => text.grey)).toEqual([false, true]);
    });

    it('keeps a closing shortly before the event at its own edge', () => {
        const near = row({ opensOn: '2027-01-10', closing: 'day', closesOn: '2027-04-10', startDate: '2027-04-20', endDate: '2027-04-21' });

        const edge = 131;
        expect(near.texts[1]).toMatchObject({ at: edge - '2027-04-10'.length * 4 - 3, side: 'above' });
        expect(near.marks[0]?.stop).toBe(near.marks[1]?.from);
    });

    it('hides a faded bar running to an event outside the period, and keeps a hidden text with its mark', () => {
        const later = row({ closing: 'until_event', startDate: '2027-12-05', endDate: '2027-12-06' });
        const gone = row({ closing: 'day', closesOn: '2026-11-20' });

        expect(later.marks[0]?.shown).toBe(false);
        const goneEdge = -10;
        expect(gone.texts[1]?.at).toBe(goneEdge);
    });

    it('names the events sharing days, surely or maybe', () => {
        const others = [event({ id: 'b', name: 'B' }), event({ id: 'c', name: 'C', approximate: true })];

        expect(row({}, others).overlaps).toEqual([t('events.calendar.overlap', { names: 'B' }), t('events.calendar.maybeOverlap', { names: 'C' })]);
    });
});
