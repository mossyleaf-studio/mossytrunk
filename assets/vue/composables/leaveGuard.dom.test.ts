import { beforeEach, describe, expect, it } from 'vitest';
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
});
