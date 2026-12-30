import { createApp, h, nextTick, ref, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import planning from '../../../i18n/fr/planning.json';
import ReadyByBox from './ReadyByBox.vue';

const answers = vi.hoisted(() => new Map<string, (event: unknown) => void>());
vi.mock('../../../infrastructure/api/events.ts', () => ({ freshEvent: (id: string) => new Promise((resolve) => answers.set(id, resolve)) }));
vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

document.body.dataset['locale'] = 'fr';

let app: App;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

const event = (readyBy: string, startDate: string, approximate = false, status = 'applied') => ({ readyBy, startDate, approximate, status });

function mount(eventId: () => string) {
    const host = document.body.appendChild(document.createElement('div'));
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: { fr: { planning } } });
    app = createApp({ render: () => h(ReadyByBox, { eventId: eventId() }) }).use(i18n);
    app.mount(host);

    return host;
}

const settle = () => new Promise((resolve) => setTimeout(resolve));

describe('ReadyByBox', () => {
    it('never shows the day of another event when an answer comes late', async () => {
        const id = ref('a');
        const host = mount(() => id.value);
        id.value = 'b';
        await nextTick();

        answers.get('b')?.(event('2027-07-01', '2027-07-01', true));
        answers.get('a')?.(event('2027-04-21', '2027-04-24'));
        await new Promise((resolve) => setTimeout(resolve));

        expect(host.textContent).toContain('(estimation)');
        expect(host.textContent).not.toContain('pas encore confirmé');
    });

    it('drops the day of the previous event as soon as another is selected', async () => {
        const id = ref('a');
        const host = mount(() => id.value);
        answers.get('a')?.(event('2027-04-21', '2027-04-24'));
        await settle();
        expect(host.textContent).toContain('Prêt le 21 avril');

        id.value = 'b';
        await nextTick();

        expect(host.textContent).not.toContain('21 avril');
    });

    it.each([
        ['confirmed', event('2027-12-09', '2027-12-12', false, 'confirmed'), 'Prêt le 9 décembre', "3 jours avant l'événement."],
        ['a margin of one day', event('2027-12-09', '2027-12-10', false, 'confirmed'), 'Prêt le 9 décembre', "1 jour avant l'événement."],
        ['no margin', event('2027-12-09', '2027-12-09', false, 'confirmed'), 'Prêt le 9 décembre', "Le jour même de l'événement."],
        ['to apply', event('2027-12-09', '2027-12-12', false, 'to_apply'), 'Prêt le 9 décembre', "3 jours avant l'événement, qui n'est pas encore confirmé."],
        ['to apply with no margin', event('2027-12-09', '2027-12-09', false, 'to_apply'), 'Prêt le 9 décembre', "Le jour même de l'événement, qui n'est pas encore confirmé."],
        ['a month', event('2027-06-28', '2027-07-01', true), 'Prêt le 28 juin (estimation)', 'Compté depuis le 1er juillet. La sortie suivra les jours précis une fois connus.'],
        ['refused', event('2027-12-09', '2027-12-12', false, 'refused'), 'Prêt le 9 décembre', "3 jours avant l'événement."],
        ['ready on the first of a month', event('2027-07-01', '2027-07-04', false, 'confirmed'), 'Prêt le 1er juillet', "3 jours avant l'événement."],
    ])('words the ready day: %s', async (_case, found, title, detail) => {
        const host = mount(() => 'a');
        answers.get('a')?.(found);
        await settle();

        expect(host.querySelector('strong')?.textContent).toBe(title);
        expect(host.querySelector('.ready-by-box__detail')?.textContent).toBe(detail);
    });
});
