import { describe, expect, it } from 'vitest';
import { ref } from 'vue';
import { firstError } from './loadErrors.ts';

describe('firstError', () => {
    it('is null while every load succeeded', () => {
        expect(firstError(ref<Error | null>(null), ref<Error | null>(null)).value).toBeNull();
    });

    it('gives the first load that failed', () => {
        const down = new Error('down');

        expect(firstError(ref<Error | null>(null), ref<Error | null>(down), ref<Error | null>(new Error('later'))).value).toBe(down);
    });

    it('follows a failure that clears', () => {
        const failure = ref<Error | null>(new Error('down'));
        const first = firstError(failure);

        failure.value = null;

        expect(first.value).toBeNull();
    });
});
