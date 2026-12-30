import { beforeEach, describe, expect, it, vi } from 'vitest';
import { freshEvent, updateEvent } from '../infrastructure/api/events.ts';
import type { Cents } from '../domain/cents.ts';
import type { EventDetail } from '../domain/event.ts';
import type { EventStatus } from '../domain/eventApplication.ts';
import { useEvent } from './useEvent.ts';

vi.mock('../infrastructure/api/events.ts', () => ({ freshEvent: vi.fn(), updateEvent: vi.fn(), loadEvent: vi.fn(), loadEventReport: vi.fn(), loadSalesTarget: vi.fn() }));
vi.mock('../infrastructure/api/planning.ts', () => ({ loadEventPreparation: vi.fn() }));

const stored = (status: EventStatus): EventDetail => ({
    status, name: 'Renamed elsewhere', approximate: false, id: 'fair', location: 'Lyon', startDate: '2027-07-01', endDate: '2027-07-01',
    timing: 'upcoming', readyBy: '2027-06-28', readyDaysBefore: null, expenses: [], expensesTotal: 0 as Cents, donations: [], donationsTotal: 0 as Cents,
    opensOn: null, closing: 'not_announced', closesOn: null, applicationLink: null, priority: 0, attendance: null, notes: null, sentOn: null,
});

describe('changeStatus', () => {
    beforeEach(() => vi.clearAllMocks());

    it('sends the event as stored now with the new status', async () => {
        vi.mocked(freshEvent).mockResolvedValue(stored('to_apply'));
        expect(await useEvent('fair').changeStatus('to_apply', 'applied')).toBe(true);
        expect(updateEvent).toHaveBeenCalledWith('fair', expect.objectContaining({ name: 'Renamed elsewhere', status: 'applied' }));
    });

    it('saves nothing when the status changed elsewhere', async () => {
        vi.mocked(freshEvent).mockResolvedValue(stored('applied'));
        expect(await useEvent('fair').changeStatus('to_apply', 'applied')).toBe(false);
        expect(updateEvent).not.toHaveBeenCalled();
    });
});
