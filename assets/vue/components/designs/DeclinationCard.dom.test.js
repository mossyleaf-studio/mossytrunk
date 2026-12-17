import { createApp, h, nextTick, ref } from 'vue';
import { createI18n } from 'vue-i18n';
import { TooltipProvider } from 'reka-ui';
import { afterEach, describe, expect, it, vi } from 'vitest';
import DeclinationCard from './DeclinationCard.vue';

vi.mock('../../i18n/index.js', () => ({ t: (key) => key }));
vi.mock('../../composables/useProductTypes.js', () => ({
    useProductTypes: () => ({ types: ref([]), variantsOf: () => [] }),
}));

const declination = (overrides = {}) => ({
    id: 'd1',
    productName: 'Aurore',
    sellingPrice: 500,
    variants: ['S'],
    adaptations: ['Cadre'],
    doneAdaptations: [],
    ready: false,
    productId: null,
    displayName: 'Aurore',
    gabarit: { name: 'Affiche', typeId: 't1', typeName: 'Poster', prefixesNames: false },
    ...overrides,
});

let host;
let current;

const mountCard = async (submit = async () => {}) => {
    host = document.createElement('div');
    document.body.append(host);
    current = ref(declination());
    const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: {} });
    createApp({
        render: () => h(TooltipProvider, null, () => h(DeclinationCard, { declination: current.value, submit })),
    }).use(i18n).mount(host);
    await nextTick();
};

const nameInput = () => host.querySelector('input[type="text"]');
const type = async (value) => {
    nameInput().value = value;
    nameInput().dispatchEvent(new Event('input'));
    await nextTick();
};

afterEach(() => host.remove());

describe('DeclinationCard form', () => {
    it('keeps what is typed when a refresh brings the same declination as a new object', async () => {
        await mountCard();
        await type('Aurore boréale');

        current.value = declination();
        await nextTick();

        expect(nameInput().value).toBe('Aurore boréale');
    });

    it('keeps what is typed when another part of the declination changes', async () => {
        await mountCard();
        await type('Aurore boréale');

        current.value = declination({ doneAdaptations: ['Cadre'], ready: true });
        await nextTick();

        expect(nameInput().value).toBe('Aurore boréale');
    });

    it('follows the saved declination once nothing is being edited', async () => {
        await mountCard();

        current.value = declination({ productName: 'Brume' });
        await nextTick();

        expect(nameInput().value).toBe('Brume');
    });

    it('settles on the saved content after a save', async () => {
        await mountCard();
        await type('Brume');

        current.value = declination({ productName: 'Brume' });
        await nextTick();
        current.value = declination({ productName: 'Rosée' });
        await nextTick();

        expect(nameInput().value).toBe('Rosée');
    });

    it('shows the trimmed name the server stored after a save', async () => {
        await mountCard();
        await type(' Brume ');
        host.querySelector('form').dispatchEvent(new Event('submit'));
        await new Promise((resolve) => setTimeout(resolve));

        current.value = declination({ productName: 'Brume' });
        await nextTick();

        expect(nameInput().value).toBe('Brume');
        expect(host.querySelector('button[type="submit"]')).toBeNull();
    });
});
