import { monthDates, nextStatuses, sortUnconfirmed, type EventStatus, type UnconfirmedEvent } from './eventApplication.ts';
import { describe, expect, it } from 'vitest';
import type { Cents } from './cents.ts';
import { eventChoices, eventOn, pastEvents, releaseEventOptions, restockEventOptions, takesEvent, upcomingEvents, withStatus, type EventDetail, type EventSummary } from './event.ts';

const zero = 0 as Cents;
const event = (id: string, timing: EventSummary['timing'], startDate: string): EventSummary => ({
    id, name: id, timing, startDate, endDate: startDate, location: '', days: 1, expensesTotal: zero, orderCount: 0, turnover: zero, costOfGoods: zero, urssaf: zero, result: zero, unexplainedUnits: 0,
});
const events = [event('later', 'upcoming', '2026-07-01'), event('old', 'past', '2026-01-01'), event('now', 'ongoing', '2026-05-01'), event('recent', 'past', '2026-03-01'), event('soon', 'upcoming', '2026-06-01')];
const ids = (list: { id: string }[]) => list.map(({ id }) => id);
const windows = [
    { id: 'fair', startDate: '2026-03-07', endDate: '2026-03-09' },
    { id: 'same-day', startDate: '2026-03-09', endDate: '2026-03-09' },
];

describe('eventOn', () => {
    it('finds the event from its first to its last day, the first listed when two share a day', () => {
        expect(eventOn(windows, '2026-03-07')).toBe('fair');
        expect(eventOn(windows, '2026-03-09')).toBe('fair');
        expect(eventOn([...windows].reverse(), '2026-03-09')).toBe('same-day');
    });

    it('finds none outside every event', () => {
        expect(eventOn(windows, '2026-03-06')).toBe('');
        expect(eventOn(windows, '2026-03-10')).toBe('');
    });
});

describe('takesEvent', () => {
    it('is for a market, and for a channel not known yet', () => {
        expect(takesEvent('market')).toBe(true);
        expect(takesEvent(undefined)).toBe(true);
        expect(takesEvent('online')).toBe(false);
    });
});

describe('upcoming and past events', () => {
    it('orders what is not past by start date, and what is past from the latest', () => {
        expect(ids(upcomingEvents(events))).toEqual(['now', 'soon', 'later']);
        expect(ids(pastEvents(events))).toEqual(['recent', 'old']);
    });
});

describe('events offered by the forms', () => {
    it('offers a restock the events not started yet, and a release all those not past by start date', () => {
        expect(ids(restockEventOptions(events))).toEqual(['later', 'soon']);
        expect(ids(releaseEventOptions(events))).toEqual(['now', 'soon', 'later']);
    });

    it('puts the chosen event first when it no longer qualifies, and leaves it in place when it does', () => {
        expect(ids(restockEventOptions(events, { id: 'now', name: 'now' }))).toEqual(['now', 'later', 'soon']);
        expect(ids(releaseEventOptions(events, { id: 'old', name: 'old' }))).toEqual(['old', 'now', 'soon', 'later']);
        expect(ids(releaseEventOptions(events, { id: 'later', name: 'later' }))).toEqual(['now', 'soon', 'later']);
    });
});

describe('unconfirmed events', () => {
    it('gives a whole month its first and last day', () => {
        expect(monthDates('2028-02')).toEqual({ startDate: '2028-02-01', endDate: '2028-02-29' });
        expect(monthDates('')).toEqual({ startDate: '', endDate: '' });
    });

    it('lists what can still be applied to first, soonest event first', () => {
        const event = (status: EventStatus, startDate: string): UnconfirmedEvent => ({ id: startDate, name: '', location: '', startDate, endDate: startDate, status, approximate: false, timing: 'upcoming', opensOn: null, closing: 'not_announced', closesOn: null, priority: 0, sentOn: null });
        const sorted = sortUnconfirmed([event('dropped', '2027-01-01'), event('applied', '2027-09-01'), event('to_apply', '2027-03-01'), event('refused', '2027-02-01')], '2026-12-28');

        expect(sorted.map(({ startDate }) => startDate)).toEqual(['2027-03-01', '2027-09-01', '2027-01-01', '2027-02-01']);
    });

    it('puts the higher priority first, but keeps called off events last', () => {
        const event = (id: string, status: EventStatus, startDate: string, priority: number): UnconfirmedEvent => ({ id, name: '', location: '', startDate, endDate: startDate, status, approximate: false, timing: 'upcoming', opensOn: null, closing: 'not_announced', closesOn: null, priority, sentOn: null });
        const sorted = sortUnconfirmed([event('soon', 'applied', '2027-01-01', 0), event('gone', 'dropped', '2027-01-01', 9), event('most', 'to_apply', '2027-09-01', 2), event('more', 'applied', '2027-08-01', 1)], '2026-12-28');

        expect(sorted.map(({ id }) => id)).toEqual(['most', 'more', 'soon', 'gone']);
    });
});

describe('nextStatuses', () => {
    it('offers the next step of an application, and nothing once it is settled', () => {
        expect(nextStatuses('to_apply')).toEqual(['dropped', 'applied']);
        expect(nextStatuses('applied')).toEqual(['refused', 'confirmed']);
        expect(nextStatuses('confirmed')).toEqual([]);
        expect(['refused', 'dropped'].flatMap((status) => nextStatuses(status as EventStatus))).toEqual(['to_apply', 'to_apply']);
    });
});

describe('withStatus', () => {
    const terms = {
        name: 'Salon', location: 'Lyon', startDate: '2027-07-01', endDate: '2027-07-31', approximate: true, readyDaysBefore: 5,
        opensOn: '2026-01-01', closing: 'day' as const, closesOn: '2026-02-01', applicationLink: 'https://example.org', priority: 2, attendance: 0, notes: 'a\nb',
    };
    const applied: EventDetail = {
        ...terms, status: 'applied', id: 'fair', timing: 'upcoming', readyBy: '2027-06-26', expenses: [], expensesTotal: zero, donations: [], donationsTotal: zero, sentOn: null,
    };

    it('changes the status and nothing else', () => {
        expect(withStatus(applied, 'refused')).toEqual({ ...terms, status: 'refused' });
    });

    it('takes the exact days of an event kept by month', () => {
        const days = { startDate: '2027-07-10', endDate: '2027-07-11' };
        expect(withStatus(applied, 'confirmed', days)).toEqual({ ...terms, ...days, approximate: false, status: 'confirmed' });
    });
});

describe('events a release or a restock can target', () => {
    const confirmed = { id: 'sure', name: '', startDate: '2027-03-01', endDate: '2027-03-01', timing: 'upcoming' } as EventSummary;
    const other = (id: string, status: EventStatus, startDate: string): UnconfirmedEvent => ({ id, name: '', location: '', startDate, endDate: startDate, status, approximate: false, timing: 'upcoming', opensOn: null, closing: 'not_announced', closesOn: null, priority: 0, sentOn: null });
    const choices = eventChoices([confirmed], [other('maybe', 'applied', '2027-02-01'), other('no', 'refused', '2027-01-01'), other('gone', 'dropped', '2027-01-02')]);

    it('lists confirmed and unconfirmed events soonest first, without called off ones', () => {
        expect(releaseEventOptions(choices).map((event) => event.id)).toEqual(['maybe', 'sure']);
    });

    it('keeps the called off event already linked', () => {
        expect(releaseEventOptions(choices, { id: 'no' }).map((event) => event.id)).toEqual(['no', 'maybe', 'sure']);
    });
});
