import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it } from 'vitest';
import ui from '../../i18n/fr/ui.json';
import FormField from './FormField.vue';

let host;

afterEach(() => host.remove());

async function mount(props, slots = () => h('input')) {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { ui } } });
    createApp({ render: () => h(FormField, props, { default: slots }) }).use(i18n).mount(host);
    await nextTick();
}

describe('FormField', () => {
    it('puts the label line above the control with the aside and the optional marker', async () => {
        await mount({ label: 'Prix', aside: 'principal', optional: true });
        const field = host.querySelector('.form-field');
        expect(field.children[0].classList.contains('form-field__line')).toBe(true);
        expect(field.children[1].classList.contains('form-field__control')).toBe(true);
        expect(field.querySelector('.form-field__line').textContent.replace(/\s+/g, ' ')).toBe('Prix facultatif principal');
    });

    it('keeps the aside inside the accessible name of a label field', async () => {
        await mount({ label: 'Prix Etsy', aside: 'suit Marchés' });
        expect(host.querySelector('label').textContent).toContain('suit Marchés');
    });

    it('describes a group by its aside, then its hint', async () => {
        await mount({ as: 'group', label: 'Prix', aside: 'principal', hint: 'Aide' });
        const group = host.querySelector('[role="group"]');
        const [asideId, hintId] = group.getAttribute('aria-describedby').split(' ');
        expect(host.querySelector(`#${asideId}`).textContent).toBe('principal');
        expect(host.querySelector(`#${hintId}`).textContent).toBe('Aide');
    });

    it('drops the hint from the description when an error replaces it', async () => {
        await mount({ as: 'group', label: 'Prix', aside: 'principal', hint: 'Aide', error: 'Invalide' });
        const group = host.querySelector('[role="group"]');
        expect(group.getAttribute('aria-describedby').split(' ')).toHaveLength(1);
    });

    it('describes nothing without aside nor hint', async () => {
        await mount({ as: 'group', label: 'Prix' });
        expect(host.querySelector('[role="group"]').hasAttribute('aria-describedby')).toBe(false);
    });
});
