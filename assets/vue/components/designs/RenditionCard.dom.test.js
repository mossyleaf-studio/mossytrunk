import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import RenditionCard from './RenditionCard.vue';

vi.mock('../../i18n/index.js', () => ({ t: (key) => key }));

const rendition = (overrides = {}) => ({
    id: 'd1',
    productName: 'Aurore',
    sellingPrice: 500,
    adaptations: ['Cadre'],
    doneAdaptations: [],
    ready: false,
    productId: null,
    displayName: 'Aurore',
    format: { name: 'Affiche', categoryId: 't1', categoryName: 'Poster', prefixesNames: false },
    ...overrides,
});

let host;
let current;

const mountCard = async (submit = async () => {}, locked = false) => {
    host = document.createElement('div');
    document.body.append(host);
    current = ref(rendition());
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({
        render: () => h(TooltipProvider, null, () => h(RenditionCard, { rendition: current.value, submit, locked, variants: ['Vert', 'Rouge'] })),
    }).use(i18n).mount(host);
    await nextTick();
};

const nameInput = () => host.querySelector('input[type="text"]');
const editButton = () => host.querySelector('button[aria-label="designs.rendition.edit"]');
const openForm = async () => {
    editButton().click();
    await nextTick();
};
const type = async (value) => {
    if (!nameInput()) await openForm();
    nameInput().value = value;
    nameInput().dispatchEvent(new Event('input'));
    await nextTick();
};

afterEach(() => host.remove());

describe('RenditionCard form', () => {
    it('keeps what is typed when a refresh brings the same rendition as a new object', async () => {
        await mountCard();
        await type('Aurore boréale');

        current.value = rendition();
        await nextTick();

        expect(nameInput().value).toBe('Aurore boréale');
    });

    it('keeps what is typed when another part of the rendition changes', async () => {
        await mountCard();
        await type('Aurore boréale');

        current.value = rendition({ doneAdaptations: ['Cadre'], ready: true });
        await nextTick();

        expect(nameInput().value).toBe('Aurore boréale');
    });

    it('follows the saved rendition once nothing is being edited', async () => {
        await mountCard();
        await openForm();

        current.value = rendition({ productName: 'Brume' });
        await nextTick();

        expect(nameInput().value).toBe('Brume');
    });

    it('settles on the saved content after a save', async () => {
        await mountCard();
        await type('Brume');

        current.value = rendition({ productName: 'Brume' });
        await nextTick();
        current.value = rendition({ productName: 'Rosée' });
        await nextTick();

        expect(nameInput().value).toBe('Rosée');
    });

    it('shows the trimmed name the server stored after a save', async () => {
        await mountCard();
        await type(' Brume ');
        host.querySelector('form').dispatchEvent(new Event('submit'));
        await new Promise((resolve) => setTimeout(resolve));

        current.value = rendition({ productName: 'Brume' });
        await nextTick();
        await openForm();

        expect(nameInput().value).toBe('Brume');
        expect(host.querySelector('button[type="submit"]')).toBeNull();
    });

    it('closes the form once saved', async () => {
        await mountCard();
        await type('Brume');
        host.querySelector('form').dispatchEvent(new Event('submit'));
        await new Promise((resolve) => setTimeout(resolve));
        await nextTick();

        expect(host.querySelector('form')).toBeNull();
    });
});

describe('RenditionCard product line', () => {
    it('says what the rendition becomes, without a coloured top border', async () => {
        await mountCard();

        const line = host.querySelector('.rendition__line');
        expect(line.textContent).toContain('designs.rendition.becomes');
        expect(line.textContent).toContain('Aurore');
        expect(line.textContent).toContain('Vert / Rouge');
        expect(host.querySelector('article').className).not.toContain('--ready');
        expect(nameInput()).toBeNull();
    });

    it('opens the edit form from the line', async () => {
        await mountCard();
        await openForm();

        expect(nameInput().value).toBe('Aurore');
    });

    it('leaves the variants of a produced rendition to its product', async () => {
        await mountCard(undefined, true);

        current.value = rendition({ productId: 'p1' });
        await nextTick();

        expect(host.querySelector('.rendition__line').textContent).not.toContain('Vert');
    });

    it('cannot be edited once it is a product', async () => {
        await mountCard(undefined, true);

        expect(editButton()).toBeNull();
        expect(host.querySelector('.rendition__line').textContent).toContain('Aurore');
    });
});
