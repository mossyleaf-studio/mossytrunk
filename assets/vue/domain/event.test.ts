import { describe, expect, it } from 'vitest';
import { eventOn, takesEvent } from './event.ts';

const events = [
    { id: 'fair', startDate: '2026-03-07', endDate: '2026-03-09' },
    { id: 'same-day', startDate: '2026-03-09', endDate: '2026-03-09' },
];

describe('eventOn', () => {
    it('finds the event from its first to its last day, the first listed when two share a day', () => {
        expect(eventOn(events, '2026-03-07')).toBe('fair');
        expect(eventOn(events, '2026-03-09')).toBe('fair');
        expect(eventOn([...events].reverse(), '2026-03-09')).toBe('same-day');
    });

    it('finds none outside every event', () => {
        expect(eventOn(events, '2026-03-06')).toBe('');
        expect(eventOn(events, '2026-03-10')).toBe('');
    });
});

describe('takesEvent', () => {
    it('is for a market, and for a channel not known yet', () => {
        expect(takesEvent('market')).toBe(true);
        expect(takesEvent(undefined)).toBe(true);
        expect(takesEvent('online')).toBe(false);
    });
});
