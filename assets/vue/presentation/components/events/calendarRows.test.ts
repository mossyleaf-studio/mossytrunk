import { describe, expect, it, vi } from 'vitest';
import { rowOf } from './calendarRows.ts';
import { t } from '../../../i18n/index.ts';
import { periodOf } from '../../../domain/eventCalendar.ts';
import type { UnconfirmedEvent } from '../../../domain/eventApplication.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (...args: unknown[]) => JSON.stringify(args) }));
vi.mock('../../../i18n/useDate.ts', () => ({ formatDate: (day: string) => day, formatDateSpan: (from: string, to: string) => `${from} ${to}`, formatLongMonth: (month: string) => month, formatMonth: (month: string) => month }));

const TODAY = '2026-12-28';
const PERIOD = periodOf('2026-12');

const event = (over: Partial<UnconfirmedEvent> = {}): UnconfirmedEvent => ({
    id: 'a', name: 'A', location: 'Lyon', startDate: '2027-07-10', endDate: '2027-07-12', status: 'to_apply', approximate: false, opensOn: null, closing: 'not_announced', closesOn: null, timing: 'upcoming', ...over,
});
const row = (over: Partial<UnconfirmedEvent> = {}, others: UnconfirmedEvent[] = []) => rowOf(event(over), [event(over), ...others], PERIOD, TODAY);

describe('calendar row', () => {
    it.each([
        ['both ends', { opensOn: '2027-01-01', closing: 'day', closesOn: '2027-01-31' }, 'application', 31, 31, null],
        ['until the event', { opensOn: '2027-07-01', closing: 'until_event' }, 'application', 212, 10, null],
        ['opening only', { opensOn: '2027-01-01' }, 'opening', 31, 1, 'unknownClosing'],
        ['closing only', { closing: 'day', closesOn: '2027-01-01' }, 'closing', 31, 1, 'unknownOpening'],
    ] as const)('draws an application with %s', (_, over, kind, from, span, unknown) => {
        const { marks, unknownEnd } = row(over);

        expect(marks[0]).toMatchObject({ kind, from, span });
        expect(unknownEnd).toBe(unknown && t(`events.calendar.${unknown}`));
    });

    it('draws no application without a day, and tells approximate dates apart', () => {
        expect(row().marks.map((mark) => mark.kind)).toEqual(['days']);
        expect(row().unknownEnd).toBeNull();
        expect(row({ approximate: true, startDate: '2027-07-01', endDate: '2027-07-31' }).marks[0]).toMatchObject({ kind: 'approximate', span: 31 });
    });

    it.each([
        ['2026-11-30', false],
        ['2026-12-01', true],
        ['2027-11-30', true],
        ['2027-12-01', false],
    ])('shows a one-day event on %s: %s', (day, shown) => {
        expect(row({ startDate: day, endDate: day }).marks[0]?.shown).toBe(shown);
    });

    it('reads the last day, one day left, or the status', () => {
        expect(row({ closing: 'day', closesOn: TODAY }).reading).toBe(t('events.calendar.reading.lastDay'));
        expect(row({ closing: 'day', closesOn: '2026-12-29' }).reading).toBe(t('events.calendar.reading.daysLeft', { n: 1 }, 1));
        expect(row({ status: 'applied' }).reading).toBe(t('events.status.applied'));
        expect(row({ status: 'confirmed' }).reading).toBe(t('events.status.confirmed'));
    });

    it('names the events sharing days, surely or maybe', () => {
        const others = [event({ id: 'b', name: 'B' }), event({ id: 'c', name: 'C', approximate: true })];

        expect(row({}, others).overlaps).toEqual([t('events.calendar.overlap', { names: 'B' }), t('events.calendar.maybeOverlap', { names: 'C' })]);
    });
});
