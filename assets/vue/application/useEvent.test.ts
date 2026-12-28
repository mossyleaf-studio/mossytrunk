import { beforeEach, describe, expect, it, vi } from 'vitest';
import { freshEvent, updateEvent } from '../infrastructure/api/events.ts';
import { useEvent } from './useEvent.ts';

vi.mock('../infrastructure/api/events.ts', () => ({ freshEvent: vi.fn(), updateEvent: vi.fn(), loadEvent: vi.fn(), loadEventReport: vi.fn(), loadSalesTarget: vi.fn() }));
vi.mock('../infrastructure/api/planning.ts', () => ({ loadEventPreparation: vi.fn() }));

const stored = (status: string) => ({ status, name: 'Renamed elsewhere', approximate: false });

describe('changeStatus', () => {
    beforeEach(() => vi.clearAllMocks());

    it('sends the event as stored now with the new status', async () => {
        vi.mocked(freshEvent).mockResolvedValue(stored('to_apply') as never);
        expect(await useEvent('fair').changeStatus('to_apply', 'applied')).toBe(true);
        expect(updateEvent).toHaveBeenCalledWith('fair', expect.objectContaining({ name: 'Renamed elsewhere', status: 'applied' }));
    });

    it('saves nothing when the status changed elsewhere', async () => {
        vi.mocked(freshEvent).mockResolvedValue(stored('applied') as never);
        expect(await useEvent('fair').changeStatus('to_apply', 'applied')).toBe(false);
        expect(updateEvent).not.toHaveBeenCalled();
    });
});
