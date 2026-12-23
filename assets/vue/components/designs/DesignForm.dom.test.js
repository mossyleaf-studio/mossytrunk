import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import DesignForm from './DesignForm.vue';

vi.mock('../../i18n/index.js', () => ({ t: (key) => key }));

let host;

afterEach(() => host.remove());

async function settle() {
    for (let turn = 0; turn < 4; turn += 1) await nextTick();
}

function mount(props) {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({ render: () => h(TooltipProvider, null, () => h(DesignForm, { collections: [], createCollection: async () => ({}), ...props })) }).use(i18n).mount(host);
    return settle();
}

const variantInput = () => host.querySelector('input[aria-label="products.variantsInput.inputLabel"]');

describe('DesignForm', () => {
    it('declares the variants typed for a new design', async () => {
        const submit = vi.fn(async () => ({ id: 'd1' }));
        await mount({ submit });

        variantInput().value = 'Vert';
        variantInput().dispatchEvent(new Event('input', { bubbles: true }));
        variantInput().dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await settle();
        host.querySelector('form').dispatchEvent(new Event('submit'));
        await settle();

        expect(submit).toHaveBeenCalledWith(expect.objectContaining({ variants: ['Vert'] }));
    });

    it('leaves the variants of an existing design to its page', async () => {
        await mount({ submit: async () => ({}), design: { id: 'd1', name: 'Lichen', collection: null, notes: null } });

        expect(variantInput()).toBeNull();
    });

    it('creates a collection on the spot, picks it and keeps what was typed', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const createCollection = vi.fn(async () => ({ id: 'c1' }));
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        const collections = [{ id: 'c1', name: 'Sous-bois' }];
        createApp({ render: () => h(TooltipProvider, null, () => h(DesignForm, { collections, createCollection, submit: async () => ({}) })) }).use(i18n).mount(host);
        await settle();
        const name = host.querySelector('input[type="text"]');
        name.value = 'Lichen';
        name.dispatchEvent(new Event('input', { bubbles: true }));

        host.querySelector('button[aria-label="designs.form.newCollection"]').click();
        await settle();
        const collectionName = host.querySelector('input[aria-label="designs.form.newCollectionName"]');
        collectionName.value = 'Sous-bois';
        collectionName.dispatchEvent(new Event('input', { bubbles: true }));
        [...host.querySelectorAll('button')].find((button) => button.textContent.includes('common.create')).click();
        await settle();

        expect(createCollection).toHaveBeenCalledWith('Sous-bois');
        expect(host.querySelector('[role="combobox"]').textContent).toContain('Sous-bois');
        expect(host.querySelector('input[type="text"]').value).toBe('Lichen');
    });
});
