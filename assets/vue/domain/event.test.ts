import { describe, expect, it } from 'vitest';
import type { Cents } from './cents.ts';
import { pastEvents, releaseEventOptions, restockEventOptions, upcomingEvents, type EventSummary } from './event.ts';

const zero = 0 as Cents;
const event = (id: string, timing: string, startDate: string): EventSummary => ({
    id, name: id, timing, startDate, endDate: startDate, location: '', days: 1, expensesTotal: zero, orderCount: 0, turnover: zero, costOfGoods: zero, urssaf: zero, result: zero, unexplainedUnits: 0,
});
const events = [event('later', 'upcoming', '2026-07-01'), event('old', 'past', '2026-01-01'), event('now', 'ongoing', '2026-05-01'), event('recent', 'past', '2026-03-01'), event('soon', 'upcoming', '2026-06-01')];
const ids = (list: { id: string }[]) => list.map(({ id }) => id);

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
