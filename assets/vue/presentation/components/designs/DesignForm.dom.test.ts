import { createApp, h, nextTick, shallowRef } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import DesignForm from './DesignForm.vue';
import { field, find, findAll, textOf, withText } from '../../domHarness.ts';
import type { Design, DesignCollection } from '../../../domain/design.ts';
import { aCategory } from '../../recordsHarness.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let host: HTMLElement;

afterEach(() => host.remove());

const aCollection = (id: string, name: string): DesignCollection => ({ id, name, description: null, current: true, validated: false, readyToValidate: false, designs: [] });

async function settle() {
    for (let turn = 0; turn < 4; turn += 1) await nextTick();
}

describe('DesignForm', () => {
    it('creates a collection on the spot, picks it and keeps what was typed', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const createCollection = vi.fn(async () => ({ id: 'c1' }));
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        const collections = [aCollection('c1', 'Sous-bois')];
        createApp({ render: () => h(TooltipProvider, null, () => h(DesignForm, { collections, createCollection, submit: async () => {} })) }).use(i18n).mount(host);
        await settle();
        const name = field('input[type="text"]', host);
        name.value = 'Lichen';
        name.dispatchEvent(new Event('input', { bubbles: true }));

        find('button[aria-label="designs.form.newCollection"]', host).click();
        await settle();
        const collectionName = field('input[aria-label="designs.form.newCollectionName"]', host);
        collectionName.value = 'Sous-bois';
        collectionName.dispatchEvent(new Event('input', { bubbles: true }));
        present(findAll('button', host).find((button) => textOf(button).includes('common.create'))).click();
        await settle();

        expect(createCollection).toHaveBeenCalledWith('Sous-bois');
        expect(find('[role="combobox"]', host).textContent).toContain('Sous-bois');
        expect(field('input[type="text"]', host).value).toBe('Lichen');
    });

    const fill = (input: HTMLInputElement | HTMLTextAreaElement, value: string) => {
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
    };

    type Props = Partial<InstanceType<typeof DesignForm>['$props']> & { collections: DesignCollection[] };

    async function mountArriving(props: Props) {
        host = document.createElement('div');
        document.body.append(host);
        const arriving = shallowRef(props);
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        createApp({ render: () => h(TooltipProvider, null, () => h(DesignForm, { createCollection: async () => ({ id: 'c1' }), submit: async () => {}, ...arriving.value })) }).use(i18n).mount(host);
        await settle();
        return async (next: Props) => {
            arriving.value = next;
            await settle();
        };
    }

    it('keeps the name and the notes typed when the design and the collections arrive again', async () => {
        const design: Design = { id: 'd1', name: 'Aurore', notes: null, status: 'in_progress', current: true, readyToValidate: false, collection: null, validatedAt: null, variants: [], archivedVariants: [], renditions: [] };
        const arrive = await mountArriving({ design, collections: [] });
        fill(field('input[type="text"]', host), 'Lichen');
        fill(field('textarea', host), 'Encre verte');

        await arrive({ design: { ...design, name: 'Brume', notes: 'Autre' }, collections: [aCollection('c1', 'Sous-bois')], categories: [aCategory()] });

        expect(field('input[type="text"]', host).value).toBe('Lichen');
        expect(field('textarea', host).value).toBe('Encre verte');
    });

    it('keeps the name of the collection being created when the collections arrive', async () => {
        const arrive = await mountArriving({ collections: [] });
        find('button[aria-label="designs.form.newCollection"]', host).click();
        await settle();
        fill(field('input[aria-label="designs.form.newCollectionName"]', host), 'Sous-bois');

        await arrive({ collections: [aCollection('c1', 'Mousse')], categories: [aCategory()] });

        expect(field('input[aria-label="designs.form.newCollectionName"]', host).value).toBe('Sous-bois');
    });

    it('creates a design with the categories and variants picked', async () => {
        host = document.createElement('div');
        document.body.append(host);
        const submit = vi.fn(async () => ({ id: 'd1' }));
        const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
        const categories = [aCategory()];
        createApp({ render: () => h(TooltipProvider, null, () => h(DesignForm, { collections: [], categories, createCollection: async () => ({ id: 'c1' }), submit })) }).use(i18n).mount(host);
        await settle();
        withText(host.querySelectorAll('button'), 'Print').click();
        const variant = field('.variants-input input', host);
        variant.value = 'vert';
        variant.dispatchEvent(new Event('input', { bubbles: true }));
        variant.dispatchEvent(new Event('blur', { bubbles: true }));
        await settle();
        find('form', host).dispatchEvent(new Event('submit'));
        await settle();

        expect(submit).toHaveBeenCalledWith({ name: '', collectionId: null, notes: null, categoryIds: ['t1'], variants: ['vert'] });
    });
});
