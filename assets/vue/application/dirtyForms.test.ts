import { beforeEach, describe, expect, it } from 'vitest';
import { anyFormDirty, clearDirtyForms, trackDirty } from './dirtyForms.ts';

describe('dirty forms registry', () => {
    beforeEach(clearDirtyForms);

    it('is clean when nothing is tracked', () => {
        expect(anyFormDirty()).toBe(false);
    });

    it('stays dirty until every dirty form is clean', () => {
        const first = Symbol('first');
        const second = Symbol('second');

        trackDirty(first, true);
        trackDirty(second, true);
        trackDirty(first, false);
        expect(anyFormDirty()).toBe(true);
        trackDirty(second, false);
        expect(anyFormDirty()).toBe(false);
    });

    it('counts a form once however often it reports', () => {
        const form = Symbol('form');

        trackDirty(form, true);
        trackDirty(form, true);
        trackDirty(form, false);

        expect(anyFormDirty()).toBe(false);
    });

    it('forgets everything when cleared', () => {
        trackDirty(Symbol('form'), true);
        clearDirtyForms();

        expect(anyFormDirty()).toBe(false);
    });
});
