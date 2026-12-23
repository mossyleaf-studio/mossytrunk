import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import CategoryVariantsEditor from './CategoryVariantsEditor.vue';

vi.mock('../../i18n/index.js', () => ({ t: (key) => key }));

let host;

afterEach(() => host.remove());

async function settle() {
    await new Promise((resolve) => setTimeout(resolve));
    await nextTick();
}

function mount(persisted) {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    const props = { modelValue: ['Vert', 'Rouge'], archived: ['Rouge'], sortable: false, rename: async () => {}, ...persisted };
    createApp({ render: () => h(TooltipProvider, null, () => h(CategoryVariantsEditor, props)) }).use(i18n).mount(host);
    return settle();
}

const click = async (label) => {
    host.querySelector(`button[aria-label="products.categories.variants.${label}"]`).click();
    await settle();
};

const add = async (label) => {
    const input = host.querySelector('.category-variants__new input');
    input.value = label;
    input.dispatchEvent(new Event('input'));
    await click('add');
};

const rows = () => [...host.querySelectorAll('.category-variants__label')].map((row) => row.textContent.trim().split(' ')[0]);

describe('CategoryVariantsEditor saving at once', () => {
    it('writes each change and leaves the list to whoever reloads it', async () => {
        const writes = { persistAdd: vi.fn(), persistRemove: vi.fn(), persistArchive: vi.fn() };
        await mount(writes);

        await add(' Or ');
        await click('remove');
        await click('archive');
        await click('restore');

        expect(writes.persistAdd).toHaveBeenCalledWith('Or');
        expect(writes.persistRemove).toHaveBeenCalledWith('Vert');
        expect(writes.persistArchive.mock.calls).toEqual([['Vert', true], ['Rouge', false]]);
        expect(rows()).toEqual(['Vert', 'Rouge']);
        expect(host.querySelector('button[aria-label="products.categories.variants.moveUp"]')).toBeNull();
    });

    it('says why a change was refused', async () => {
        await mount({ persistRemove: async () => { throw new Error('Sold'); } });

        await click('remove');

        expect(host.textContent).toContain('Sold');
        expect(rows()).toEqual(['Vert', 'Rouge']);
    });
});
