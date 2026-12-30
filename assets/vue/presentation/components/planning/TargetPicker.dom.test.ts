import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import TargetPicker from './TargetPicker.vue';
import type { EventSummary } from '../../../domain/event.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

vi.mock('./ReadyByBox.vue', () => ({ default: { render: () => null } }));

let host: HTMLElement;

afterEach(() => host.remove());

describe('TargetPicker', () => {
    it('says there is no event only once the events are loaded', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const loaded = ref(false);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({
            render: () => h(TargetPicker, { label: 'Cible', dayLabel: 'Jour', moment: 'event', events: [], eventsLoaded: loaded.value }),
        }).use(i18n).mount(host);
        await nextTick();
        expect(host.textContent).not.toContain('planning.form.noEvent');

        loaded.value = true;
        await nextTick();

        expect(host.textContent).toContain('planning.form.noEvent');
    });

    it.each([[6, false], [7, true]])('marks the chosen one of %i events with a check, scrolling: %s', async (count, scrolls) => {
        host = document.createElement('div');
        document.body.append(host);
        const events = Array.from({ length: count }, (_, i) => ({ id: `e${i}`, name: `Salon ${i}`, location: 'Lille', startDate: '2027-07-01', endDate: '2027-07-02', timing: 'upcoming' }) as EventSummary);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({
            render: () => h(TargetPicker, { label: 'Cible', dayLabel: 'Jour', moment: 'event', eventId: 'e1', events, eventsLoaded: true }),
        }).use(i18n).mount(host);
        await nextTick();

        const list = host.querySelector('.target-picker__events');
        expect(list?.querySelectorAll('.radio-card__ring')).toHaveLength(0);
        expect(list?.querySelectorAll('.radio-card__check svg')).toHaveLength(1);
        expect(list?.querySelector('[data-state="checked"] .radio-card__check svg')).not.toBeNull();
        expect(host.querySelector('.target-picker__frame--scrolls') !== null).toBe(scrolls);
    });
});
