import { createApp, h, nextTick, ref, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import ReadyByBox from './ReadyByBox.vue';

const answers = vi.hoisted(() => new Map<string, (event: unknown) => void>());
vi.mock('../../../infrastructure/api/events.ts', () => ({ freshEvent: (id: string) => new Promise((resolve) => answers.set(id, resolve)) }));
vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let app: App;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

const event = (readyBy: string, startDate: string, approximate = false) => ({ readyBy, startDate, approximate, status: 'applied' });

describe('ReadyByBox', () => {
    it('never shows the day of another event when an answer comes late', async () => {
        const id = ref('a');
        const host = document.body.appendChild(document.createElement('div'));
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        app = createApp({ render: () => h(ReadyByBox, { eventId: id.value }) }).use(i18n);
        app.mount(host);
        id.value = 'b';
        await nextTick();

        answers.get('b')?.(event('2027-07-01', '2027-07-01', true));
        answers.get('a')?.(event('2027-04-21', '2027-04-24'));
        await new Promise((resolve) => setTimeout(resolve));

        expect(host.textContent).toContain('planning.readyBy.estimate');
        expect(host.textContent).not.toContain('planning.readyBy.beforeUnconfirmed');
    });
});
