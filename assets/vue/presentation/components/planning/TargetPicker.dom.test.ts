import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import TargetPicker from './TargetPicker.vue';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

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
});
