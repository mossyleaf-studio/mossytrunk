import { createApp, h, nextTick, shallowRef } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CollectionForm from './CollectionForm.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

let app;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

describe('CollectionForm', () => {
    it('keeps the name and the description typed when the collection arrives again', async () => {
        const host = document.createElement('div');
        document.body.append(host);
        const collection = shallowRef({ id: 'c1', name: 'Sous-bois', description: null });
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        app = createApp({ render: () => h(CollectionForm, { collection: collection.value, submit: async () => {} }) }).use(i18n);
        app.mount(host);
        await nextTick();
        const name = host.querySelector('input[type="text"]');
        const description = host.querySelector('textarea');
        name.value = 'Lichen';
        name.dispatchEvent(new Event('input'));
        description.value = 'Encres vertes';
        description.dispatchEvent(new Event('input'));

        collection.value = { id: 'c1', name: 'Mousse', description: 'Autre' };
        await nextTick();

        expect(name.value).toBe('Lichen');
        expect(description.value).toBe('Encres vertes');
    });
});
