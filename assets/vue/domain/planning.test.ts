import { describe, expect, it } from 'vitest';
import { releaseOf, type Planning, type Release } from './planning.ts';
import { targetOf, targetPayload } from './target.ts';

const release = (kind: 'collection' | 'design', id: string): Release => ({ id: `r-${kind}-${id}`, owner: { kind, id, name: id }, day: '2026-05-10', event: null, past: false, tight: false, steps: [] });
const planning: Planning = { today: '2026-05-01', events: [], releases: [release('design', 'a'), release('collection', 'a')], restocks: [], commissions: [], overdue: [], late: [], thisWeek: [], later: [], waiting: [] };

describe('releaseOf', () => {
    it('finds the release of an owner by kind and id', () => {
        expect(releaseOf(planning, 'collection', 'a')?.id).toBe('r-collection-a');
        expect(releaseOf(planning, 'design', 'b')).toBeNull();
        expect(releaseOf(null, 'design', 'a')).toBeNull();
    });
});

describe('release target', () => {
    it('opens on the event of the release, else on its day', () => {
        expect(targetOf({ day: '2026-05-10', event: { id: 'e', name: 'Event', start: '2026-05-10', end: '2026-05-10', status: 'confirmed', approximate: false } })).toEqual({ moment: 'event', day: '', eventId: 'e' });
        expect(targetOf({ day: '2026-05-10', event: null })).toEqual({ moment: 'day', day: '2026-05-10', eventId: '' });
        expect(targetOf(null)).toEqual({ moment: 'day', day: '', eventId: '' });
    });

    it('sends the day or the event, never both, and nothing for what is empty', () => {
        expect(targetPayload('day', '2026-05-10', 'e')).toEqual({ day: '2026-05-10', eventId: null });
        expect(targetPayload('event', '2026-05-10', 'e')).toEqual({ day: null, eventId: 'e' });
        expect([targetPayload('day', '', ''), targetPayload('event', '', '')]).toEqual([{ day: null, eventId: null }, { day: null, eventId: null }]);
    });
});
