import { afterAll, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { pendingRequests } from './vue/infrastructure/http.ts';
import './progress-bar.ts';
import { find } from './vue/presentation/domHarness.ts';

const visible = () => document.querySelector('.progress-bar')?.classList.contains('progress-bar--visible') ?? false;
const wait = (ms: number) => vi.advanceTimersByTime(ms);
const turbo = (name: string) => document.dispatchEvent(new Event(`turbo:${name}`));

describe('progress bar', () => {
    beforeAll(() => vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'performance'] }));
    beforeEach(() => wait(1000));
    afterAll(() => vi.useRealTimers());

    it('stays hidden for a call shorter than 150 ms', () => {
        pendingRequests.value++;
        wait(149);
        expect(visible()).toBe(false);
        pendingRequests.value--;
        wait(500);

        expect(visible()).toBe(false);
    });

    it('shows after 150 ms and stays at least 300 ms', () => {
        pendingRequests.value++;
        wait(150);
        expect(visible()).toBe(true);
        pendingRequests.value--;

        wait(299);
        expect(visible()).toBe(true);
        wait(1);
        expect(visible()).toBe(false);
    });

    it('finishes after the last of several calls', () => {
        pendingRequests.value++;
        pendingRequests.value++;
        wait(150);
        pendingRequests.value--;
        wait(1000);
        expect(visible()).toBe(true);

        pendingRequests.value--;
        wait(1000);
        expect(visible()).toBe(false);
    });

    it('makes one crawl over a Turbo visit and the calls of the new page', () => {
        turbo('visit');
        wait(150);
        const bar = find('.progress-bar');
        const remove = vi.spyOn(bar.classList, 'remove');
        turbo('load');
        wait(79);
        pendingRequests.value++;
        wait(1000);

        expect(remove).not.toHaveBeenCalled();
        expect(visible()).toBe(true);
        pendingRequests.value--;
        wait(1000);
        expect(visible()).toBe(false);
        remove.mockRestore();
    });
});
