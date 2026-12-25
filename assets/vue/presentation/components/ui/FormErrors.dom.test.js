import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ui from '../../../i18n/fr/ui.json';
import FormErrors from './FormErrors.vue';
import FormField from './FormField.vue';

let host;
let errors;
let submits;

beforeEach(() => {
    Element.prototype.scrollIntoView = vi.fn();
});
afterEach(() => host.remove());

async function mount(counted = false) {
    host = document.createElement('div');
    document.body.append(host);
    errors = ref({});
    submits = ref(0);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { ui } } });
    createApp({
        render: () => h('form', null, [
            h(FormErrors, { errors: errors.value, submits: counted ? submits.value : null }),
            h(FormField, { label: 'Nom', error: errors.value.name }, () => h('input', { id: 'name' })),
            h(FormField, { label: 'Lieu', error: errors.value.location }, () => h('input', { id: 'location' })),
        ]),
    }).use(i18n).mount(host);
    await nextTick();
}

const settled = async () => {
    await nextTick();
    await new Promise((resolve) => requestAnimationFrame(() => setTimeout(resolve)));
    await nextTick();
};

const fail = async (value) => {
    errors.value = value;
    await settled();
};

describe('FormErrors', () => {
    it('counts the fields to fix and focuses the first invalid control', async () => {
        await mount();
        await fail({ location: 'Requis', name: 'Requis' });
        expect(host.querySelector('[role="alert"]').textContent).toBe('2 champs à corriger.');
        expect(document.activeElement).toBe(host.querySelector('#name'));
    });

    it('uses the singular for one field', async () => {
        await mount();
        await fail({ location: 'Requis' });
        expect(host.querySelector('.form-errors [role="alert"]').textContent).toBe('1 champ à corriger.');
        expect(document.activeElement).toBe(host.querySelector('#location'));
    });

    it('moves the focus to the form message', async () => {
        await mount();
        host.querySelector('#location').focus();
        await fail({ form: 'Échec' });
        expect(host.querySelector('.form-errors').textContent).toBe('Échec');
        expect(document.activeElement).toBe(host.querySelector('.form-errors__messages'));
    });

    it('shows the message of a field the form does not have, instead of counting it', async () => {
        await mount();
        await fail({ targetChosen: 'Choisissez une destination' });
        expect(host.querySelector('.form-errors').textContent).toBe('Choisissez une destination');
        expect(document.activeElement).toBe(host.querySelector('.form-errors__messages'));
    });

    it('lists the unshown message and focuses the invalid field beside it', async () => {
        await mount();
        await fail({ name: 'Requis', hidden: 'Caché' });
        expect(host.querySelector('.form-errors').textContent).toBe('Caché');
        expect(document.activeElement).toBe(host.querySelector('#name'));
    });

    it('lists a hidden message that reads like a shown one', async () => {
        await mount();
        await fail({ name: 'Requis', hidden: 'Requis' });
        expect(host.querySelector('.form-errors').textContent).toBe('Requis');
    });

    it('brings the form message into view, as it can sit above the submit button of a long form', async () => {
        await mount();
        await fail({ form: 'Échec' });
        expect(Element.prototype.scrollIntoView).toHaveBeenCalledWith({ block: 'center' });
        expect(Element.prototype.scrollIntoView.mock.contexts[0].textContent).toBe('Échec');
    });

    it('shows nothing without errors', async () => {
        await mount();
        expect(host.querySelector('.form-errors').textContent).toBe('');
    });

    it('with a submit counter, moves focus on a submit and not on a live change of the errors', async () => {
        await mount(true);
        host.querySelector('#location').focus();
        await fail({ name: 'Requis' });
        expect(document.activeElement).toBe(host.querySelector('#location'));
        submits.value += 1;
        await settled();
        expect(document.activeElement).toBe(host.querySelector('#name'));
    });
});
