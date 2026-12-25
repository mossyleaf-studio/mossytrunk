import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import reports from '../../../i18n/fr/reports.json';
import reportsPalmares from '../../../i18n/fr/reports-palmares.json';
import ui from '../../../i18n/fr/ui.json';
import ProductPalmares from './ProductPalmares.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

let host;

afterEach(() => host.remove());

const product = (id, name, figures) => ({ id, name, categoryName: 'Carte', units: 0, fullPriceUnits: 0, discountedUnits: 0, gross: 0, discount: 0, revenue: 0, margin: 0, unknownCost: false, onHand: 0, ...figures });

const products = [
    product('a', 'Aube', { units: 2, fullPriceUnits: 2, gross: 2000, revenue: 2000, margin: 100 }),
    product('b', 'Brume', { units: 9, fullPriceUnits: 6, discountedUnits: 3, gross: 1000, discount: 250, revenue: 750, margin: 900 }),
];

async function mount() {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { reports, 'reports-palmares': reportsPalmares, ui } } });
    createApp({ render: () => h(ProductPalmares, { products }) }).use(i18n).mount(host);
    await nextTick();
}

const names = () => [...host.querySelectorAll('.palmares__name')].map((node) => node.textContent);
const head = () => host.querySelector('.palmares__head').textContent;
const choose = async (label) => {
    [...host.querySelectorAll('.palmares__sort')].find((node) => node.textContent === label).click();
    await nextTick();
};

describe('ProductPalmares', () => {
    it('is a region named Palmarès with no heading of its own', async () => {
        await mount();

        expect(host.querySelector('section').getAttribute('aria-label')).toBe('Palmarès');
        expect(host.querySelector('h2')).toBeNull();
    });

    it('ranks by what was cashed, with the discount rate of a discounted product only', async () => {
        await mount();

        expect(names()).toEqual(['Aube', 'Brume']);
        const rows = host.querySelectorAll('.palmares__row');
        expect(rows[0].querySelector('.palmares__rate').textContent).toBe('');
        expect(rows[1].querySelector('.palmares__rate').textContent).toContain('25');
        expect(head()).toContain('Vendus');
        expect(head()).toContain('Remisés');
        expect(host.querySelector('.palmares__legend').textContent).toContain('Laissé en remises');
    });

    it.each([
        ['Articles vendus', ['Brume', 'Aube'], true],
        ['Marge', ['Brume', 'Aube'], false],
        ['Remises', ['Brume', 'Aube'], false],
    ])('reorders by %s and renames the last column', async (label, order, legend) => {
        await mount();
        await choose(label);

        expect(names()).toEqual(order);
        expect(host.querySelector('.palmares__head .palmares__figure').textContent).toBe(label);
        expect(host.querySelector('.palmares__legend') !== null).toBe(legend);
    });

    it('draws the full price and discounted legend for units', async () => {
        await mount();
        await choose('Articles vendus');

        expect(host.querySelector('.palmares__legend').textContent).toContain('Au plein tarif');
        expect(host.querySelector('.palmares__row .palmares__figure').textContent.trim()).toBe('9');
    });

    it('keeps one row control with its pressed state and no placeholder box', async () => {
        await mount();

        const controls = host.querySelector('.palmares__row').querySelectorAll('button');
        expect(controls).toHaveLength(1);
        expect(controls[0].getAttribute('aria-pressed')).toBe('false');
        expect(host.textContent).not.toContain('Choisissez un produit');
    });
});
