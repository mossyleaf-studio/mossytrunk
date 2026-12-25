import { beforeEach, describe, expect, it, vi } from 'vitest';
import { resetToastsForTests, useToast } from './useToast.ts';

vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

const toast = useToast();
const last = () => toast.toasts[toast.toasts.length - 1] as { type: string; duration: number; action: { run: () => void } | null };

describe('useToast', () => {
    beforeEach(resetToastsForTests);

    it('auto-dismisses successes, infos and warnings at their own pace', () => {
        toast.success('a');
        expect(last().duration).toBe(3500);
        toast.info('b');
        expect(last().duration).toBe(4000);
        toast.warning('c');
        expect(last().duration).toBe(7000);
    });

    it('keeps an error until it is closed', () => {
        toast.error('refused');
        expect(last().duration).toBe(Infinity);
        expect(last().type).toBe('error');
    });

    it('gives a toast with an undo action seven seconds', () => {
        const undo = vi.fn();
        toast.success('archived', { undo });
        expect(last()).toMatchObject({ type: 'success', duration: 7000 });
        last().action?.run();
        expect(undo).toHaveBeenCalledOnce();
    });

    it('records no action on a plain toast', () => {
        toast.success('saved');
        expect(last().action).toBeNull();
    });
});
