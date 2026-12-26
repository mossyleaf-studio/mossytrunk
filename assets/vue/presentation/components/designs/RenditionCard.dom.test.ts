import { createApp, h, nextTick, ref, type Ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import RenditionCard from './RenditionCard.vue';
import { field, find } from '../../domHarness.ts';
import { toCents } from '../../../domain/cents.ts';
import type { Rendition } from '../../../domain/design.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

const rendition = (overrides: Partial<Rendition> = {}): Rendition => ({
    id: 'd1',
    category: { id: 't1', name: 'Poster', prefixesNames: false },
    productName: 'Aurore',
    displayName: 'Aurore',
    sellingPrice: toCents(5),
    formats: [],
    productId: null,
    ...overrides,
});

let host: HTMLElement;
let current: Ref<Rendition>;

const mountCard = async (submit: () => Promise<void> = async () => {}, locked = false, overrides: Partial<Rendition> = {}) => {
    host = document.createElement('div');
    document.body.append(host);
    current = ref(rendition(overrides));
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({
        render: () => h(TooltipProvider, null, () => h(RenditionCard, { rendition: current.value, categories: [], variants: ['vert', 'rouge'], submit, locked })),
    }).use(i18n).mount(host);
    await nextTick();
};

const nameInput = () => host.querySelector('input[type="text"]');
const editButton = () => host.querySelector('button[aria-label="designs.rendition.edit"]');
const openForm = async () => {
    find('button[aria-label="designs.rendition.edit"]', host).click();
    await nextTick();
};
const type = async (value: string) => {
    if (!nameInput()) await openForm();
    const input = field('input[type="text"]', host);
    input.value = value;
    input.dispatchEvent(new Event('input'));
    await nextTick();
};

afterEach(() => host.remove());

describe('RenditionCard form', () => {
    it('keeps what is typed when a refresh brings the same rendition as a new object', async () => {
        await mountCard();
        await type('Aurore boréale');

        current.value = rendition();
        await nextTick();

        expect(field('input[type="text"]', host).value).toBe('Aurore boréale');
    });

    it('keeps what is typed when another part of the rendition changes', async () => {
        await mountCard();
        await type('Aurore boréale');

        current.value = rendition({ sellingPrice: toCents(7) });
        await nextTick();

        expect(field('input[type="text"]', host).value).toBe('Aurore boréale');
    });

    it('follows the saved rendition once nothing is being edited', async () => {
        await mountCard();
        await openForm();

        current.value = rendition({ productName: 'Brume' });
        await nextTick();

        expect(field('input[type="text"]', host).value).toBe('Brume');
    });

    it('settles on the saved content after a save', async () => {
        await mountCard();
        await type('Brume');

        current.value = rendition({ productName: 'Brume' });
        await nextTick();
        current.value = rendition({ productName: 'Rosée' });
        await nextTick();

        expect(field('input[type="text"]', host).value).toBe('Rosée');
    });

    it('shows the trimmed name the server stored after a save', async () => {
        await mountCard();
        await type(' Brume ');
        find('form', host).dispatchEvent(new Event('submit'));
        await new Promise((resolve) => setTimeout(resolve));

        current.value = rendition({ productName: 'Brume' });
        await nextTick();
        await openForm();

        expect(field('input[type="text"]', host).value).toBe('Brume');
        expect(host.querySelector('button[type="submit"]')).toBeNull();
    });

    it('closes the form once saved', async () => {
        await mountCard();
        await type('Brume');
        find('form', host).dispatchEvent(new Event('submit'));
        await new Promise((resolve) => setTimeout(resolve));
        await nextTick();

        expect(host.querySelector('form')).toBeNull();
    });
});

describe('RenditionCard product line', () => {
    it('says what the rendition becomes, without a coloured top border', async () => {
        await mountCard();

        const line = find('.rendition__line', host);
        expect(line.textContent).toContain('designs.rendition.becomes');
        expect(line.textContent).toContain('Aurore');
        expect(line.textContent).toContain('vert / rouge');
        expect(nameInput()).toBeNull();
    });

    it('opens the edit form from the line', async () => {
        await mountCard();
        await openForm();

        expect(field('input[type="text"]', host).value).toBe('Aurore');
    });

    it('cannot be edited once it is a product', async () => {
        await mountCard(undefined, true);

        expect(editButton()).toBeNull();
        expect(find('.rendition__line', host).textContent).toContain('Aurore');
    });
});
