import { beforeEach, describe, expect, it, vi } from 'vitest';
import { resetToastsForTests, useToast } from '../application/useToast.ts';

const api = { put: vi.fn(), del: vi.fn(), load: vi.fn() };
vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => api }));
vi.mock('../i18n/index.ts', () => ({ t: (key: string) => key }));

const { useReleaseActions } = await import('./useReleaseActions.ts');
const toasts = useToast().toasts as Array<{ type: string; message: string }>;
const summary = () => toasts.map((toast) => [toast.type, toast.message]);

describe('useReleaseActions', () => {
    beforeEach(() => {
        resetToastsForTests();
        vi.resetAllMocks();
    });

    it('toasts a planned release then reloads', async () => {
        const reload = vi.fn();
        await useReleaseActions({ reload }).saved('Spring', true);
        expect(summary()).toEqual([['success', 'planning.toast.planned']]);
        expect(reload).toHaveBeenCalledOnce();
    });

    it('toasts a replanned release', async () => {
        await useReleaseActions({ reload: vi.fn() }).saved('Spring', false);
        expect(summary()).toEqual([['success', 'planning.toast.replanned']]);
    });

    it('cancels a release, toasts then reloads', async () => {
        const reload = vi.fn();
        await useReleaseActions({ reload }).cancelled('Spring', { id: 'r1' });
        expect(api.del).toHaveBeenCalledWith('/api/releases/r1');
        expect(summary()).toEqual([['success', 'planning.toast.cancelled']]);
        expect(reload).toHaveBeenCalledOnce();
    });

    it('keeps the release listed when cancelling fails', async () => {
        api.del.mockRejectedValue(new Error('Refused'));
        const reload = vi.fn();
        await useReleaseActions({ reload }).cancelled('Spring', { id: 'r1' });
        expect(summary()).toEqual([['error', 'Refused']]);
        expect(reload).not.toHaveBeenCalled();
    });

    it('reloads after a step is ticked, even when it fails', async () => {
        api.put.mockRejectedValue(new Error('Refused'));
        const reload = vi.fn();
        await useReleaseActions({ reload }).ticked({ id: 'r1' }, 'print', true);
        expect(api.put).toHaveBeenCalledWith('/api/releases/r1/steps', { step: 'print', done: true });
        expect(reload).toHaveBeenCalledOnce();
    });

    it('sends one write when a step is ticked twice during the save', async () => {
        const releases = useReleaseActions({ reload: vi.fn() });

        await Promise.all([releases.ticked({ id: 'r1' }, 'print', true), releases.ticked({ id: 'r1' }, 'print', false)]);

        expect(api.put).toHaveBeenCalledOnce();
    });
});
