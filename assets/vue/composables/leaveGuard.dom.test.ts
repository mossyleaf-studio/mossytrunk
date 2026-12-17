import { beforeEach, describe, expect, it, vi } from 'vitest';
import { clearDirtyForms, trackDirty } from './dirtyForms.ts';
import { installLeaveGuard } from './leaveGuard.ts';

let answer = true;
installLeaveGuard(() => answer);

const fire = (target: EventTarget, type: string) => {
    const event = new Event(type, { cancelable: true });
    target.dispatchEvent(event);
    return event.defaultPrevented;
};

describe('leave guard', () => {
    beforeEach(() => {
        clearDirtyForms();
        answer = true;
    });

    it('lets a Turbo visit through while no form is dirty', () => {
        expect(fire(document, 'turbo:before-visit')).toBe(false);
        expect(fire(window, 'beforeunload')).toBe(false);
    });

    it('asks before a Turbo visit and cancels it when refused', () => {
        trackDirty(Symbol('form'), true);
        answer = false;

        expect(fire(document, 'turbo:before-visit')).toBe(true);
    });

    it('lets the visit go when the user confirms', () => {
        trackDirty(Symbol('form'), true);

        expect(fire(document, 'turbo:before-visit')).toBe(false);
    });

    it('asks the browser to confirm a reload while a form is dirty', () => {
        trackDirty(Symbol('form'), true);

        expect(fire(window, 'beforeunload')).toBe(true);
    });

    it('puts the history back and hides a refused back press from Turbo', () => {
        const go = vi.spyOn(history, 'go').mockImplementation(() => {});
        const turbo = vi.fn();
        window.addEventListener('popstate', turbo);
        trackDirty(Symbol('form'), true);
        answer = false;

        window.dispatchEvent(new PopStateEvent('popstate'));
        window.dispatchEvent(new PopStateEvent('popstate'));

        expect(go).toHaveBeenCalledTimes(1);
        expect(turbo).not.toHaveBeenCalled();
        window.removeEventListener('popstate', turbo);
    });

    it('lets a back press through when the user confirms', () => {
        const go = vi.spyOn(history, 'go').mockImplementation(() => {});
        const turbo = vi.fn();
        window.addEventListener('popstate', turbo);
        trackDirty(Symbol('form'), true);

        window.dispatchEvent(new PopStateEvent('popstate'));

        expect(go).not.toHaveBeenCalled();
        expect(turbo).toHaveBeenCalledTimes(1);
        window.removeEventListener('popstate', turbo);
    });
});
