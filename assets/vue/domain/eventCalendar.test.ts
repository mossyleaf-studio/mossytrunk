import { describe, expect, it } from 'vitest';
import type { UnconfirmedEvent } from './eventApplication.ts';
import { calendarGroups, inPeriod, monthOf, overlapsOf, periodOf, readingOf, shiftMonth } from './eventCalendar.ts';
import { drawnApplication, toneOf } from './calendarMarks.ts';

const TODAY = '2026-12-28';

const event = (over: Partial<UnconfirmedEvent> = {}): UnconfirmedEvent => ({
    id: 'a', name: 'A', location: 'Lyon', startDate: '2027-07-10', endDate: '2027-07-12', status: 'to_apply', approximate: false, opensOn: null, closing: 'not_announced', closesOn: null, timing: 'upcoming', priority: 0, sentOn: null, ...over,
});

describe('event calendar', () => {
    it('covers 12 whole months and moves by months', () => {
        expect(periodOf('2026-12')).toMatchObject({ start: '2026-12-01', end: '2027-11-30', days: 365 });
        expect(shiftMonth('2026-12', 3)).toBe('2027-03');
        expect(shiftMonth('2027-01', -3)).toBe('2026-10');
        expect(monthOf('2027-13', TODAY)).toBe('2026-12');
        expect(monthOf('2027-03', TODAY)).toBe('2027-03');
    });

    it.each([
        ['closed', { closing: 'day', closesOn: '2026-12-27' }],
        ['closed', { startDate: '2026-12-01', endDate: '2026-12-02', opensOn: '2026-11-01' }],
        ['closed', { closing: 'until_event', startDate: TODAY, endDate: '2026-12-30' }],
        ['untilEvent', { closing: 'until_event', approximate: true, startDate: '2026-12-01', endDate: '2026-12-31' }],
        ['opens', { opensOn: '2027-01-01', closing: 'day', closesOn: '2027-02-01' }],
        ['daysLeft', { closing: 'day', closesOn: TODAY }],
        ['untilEvent', { closing: 'until_event' }],
        ['openUnknown', { opensOn: TODAY }],
        ['unknown', {}],
    ] as const)('reads %s', (kind, over) => {
        expect(readingOf(event(over), TODAY).kind).toBe(kind);
    });

    it('orders the events to apply for by closing day, then those to check, then the sent ones and the confirmed ones', () => {
        const groups = calendarGroups([
            event({ id: 'confirmed', status: 'confirmed', startDate: '2027-01-01', endDate: '2027-01-01' }),
            event({ id: 'check' }),
            event({ id: 'closed', closing: 'day', closesOn: '2026-01-01' }),
            event({ id: 'opening', opensOn: '2027-01-01' }),
            event({ id: 'until', closing: 'until_event', startDate: '2027-03-01', endDate: '2027-03-01' }),
            event({ id: 'soon', closing: 'day', closesOn: '2027-01-15' }),
        ], periodOf('2026-12'), TODAY);

        expect(groups.map((group) => [group.key, group.events.map((each) => each.id)])).toEqual([
            ['apply', ['opening', 'soon', 'until', 'closed']],
            ['check', ['check']],
            ['confirmed', ['confirmed']],
        ]);
    });

    it('puts the higher priority first, then the nearest date still to come, closed applications last', () => {
        const groups = calendarGroups([
            event({ id: 'over', startDate: '2026-12-20', endDate: '2027-01-05', closing: 'until_event', priority: 0, status: 'applied' }),
            event({ id: 'month', startDate: '2027-01-28', endDate: '2027-01-29', status: 'applied' }),
            event({ id: 'week', opensOn: '2026-11-01', closing: 'day', closesOn: '2027-01-04', status: 'applied' }),
            event({ id: 'wanted', startDate: '2027-09-01', endDate: '2027-09-02', priority: 1, status: 'applied' }),
            event({ id: 'most', startDate: '2027-10-01', endDate: '2027-10-02', priority: 2, status: 'applied' }),
            event({ id: 'shut', closing: 'day', closesOn: '2026-01-01', priority: 9 }),
            event({ id: 'open', closing: 'day', closesOn: '2027-02-01' }),
        ], periodOf('2026-12'), TODAY);

        expect(groups.map((group) => group.events.map((each) => each.id))).toEqual([['open', 'shut'], ['most', 'wanted', 'week', 'month', 'over']]);
    });

    it('keeps an event to apply for that is not over in every period, and others only where they show', () => {
        const later = periodOf('2030-01');

        expect(inPeriod(event(), later, TODAY)).toBe(true);
        expect(inPeriod(event({ status: 'applied' }), later, TODAY)).toBe(false);
        expect(inPeriod(event({ status: 'applied', closing: 'day', closesOn: '2030-02-01' }), later, TODAY)).toBe(true);
        expect(inPeriod(event({ status: 'applied', opensOn: '2029-01-01', closing: 'day', closesOn: '2031-02-01' }), later, TODAY)).toBe(true);
    });

    it('flags an unconfirmed event sharing a day with another, surely or maybe', () => {
        const mine = event();
        const others = [mine, event({ id: 'b', startDate: '2027-07-12', endDate: '2027-07-13', status: 'confirmed' }), event({ id: 'c', startDate: '2027-07-01', endDate: '2027-07-31', approximate: true }), event({ id: 'd', startDate: '2027-07-13', endDate: '2027-07-14' })];

        expect(overlapsOf(mine, others).sure.map((each) => each.id)).toEqual(['b']);
        expect(overlapsOf(mine, others).maybe.map((each) => each.id)).toEqual(['c']);
        expect(overlapsOf(event({ id: 'b', status: 'confirmed' }), others)).toEqual({ sure: [], maybe: [] });
    });

    it.each([
        ['danger', { closing: 'day', closesOn: '2027-01-11' }],
        ['accent', { closing: 'day', closesOn: '2027-01-12' }],
        ['accent', { closing: 'until_event' }],
        ['warning', {}],
        ['muted', { status: 'applied' }],
    ] as const)('colours a reading %s', (tone, over) => {
        expect(toneOf(event(over), TODAY)).toBe(tone);
    });

    it('stops an application before the event, and fades only the unknown side', () => {
        expect(drawnApplication(event({ closing: 'until_event', opensOn: '2027-07-01' }))).toMatchObject({ shape: 'until', to: '2027-07-09', day: null });
        expect(drawnApplication(event({ closing: 'day', closesOn: '2026-12-20' }))).toMatchObject({ shape: 'closing', from: '2026-11-05', to: '2026-12-20' });
        expect(drawnApplication(event({ opensOn: '2027-07-05' }))).toMatchObject({ shape: 'opening', to: '2027-07-09' });
        expect(drawnApplication(event())).toBeNull();
    });
});

describe('the reading of an answered event', () => {
    it('gives the sending day once sent, and says when it is unknown', () => {
        expect(readingOf(event({ status: 'applied', sentOn: '2026-11-22' }), '2026-12-01')).toEqual({ kind: 'sent', day: '2026-11-22' });
        expect(readingOf(event({ status: 'applied' }), '2026-12-01')).toEqual({ kind: 'waiting' });
        expect(readingOf(event({ status: 'refused', sentOn: '2026-11-22' }), '2026-12-01')).toEqual({ kind: 'sent', day: '2026-11-22' });
        expect(readingOf(event({ status: 'dropped' }), '2026-12-01')).toEqual({ kind: 'none' });
    });
});
