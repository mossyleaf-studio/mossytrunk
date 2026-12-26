import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import reports from '../../../i18n/fr/reports.json';
import reportsPalmares from '../../../i18n/fr/reports-palmares.json';
import ui from '../../../i18n/fr/ui.json';
import ProductPalmares from './ProductPalmares.vue';
import { find, findAll } from '../../domHarness.ts';
import { toCents } from '../../../domain/cents.ts';
import type { ReportedProduct } from '../../../domain/productReport.ts';
import { present } from '../../../domain/present.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let host: HTMLElement;

afterEach(() => host.remove());

const none = toCents(0);
const product = (id: string, name: string, figures: Partial<ReportedProduct>): ReportedProduct => ({
    id, name, categoryId: 'c1', categoryName: 'Carte', units: 0, fullPriceUnits: 0, discountedUnits: 0, gross: none, discountedGross: none, discount: none, revenue: none, cost: none, margin: none, unknownCost: false, onHand: 0, ...figures,
});

const products = [
    product('a', 'Aube', { units: 2, fullPriceUnits: 2, gross: toCents(20), revenue: toCents(20), margin: toCents(1) }),
    product('b', 'Brume', { units: 9, fullPriceUnits: 6, discountedUnits: 3, gross: toCents(10), discount: toCents(2.5), revenue: toCents(7.5), margin: toCents(9) }),
];

async function mount() {
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { reports, 'reports-palmares': reportsPalmares, ui } } });
    createApp({ render: () => h(ProductPalmares, { products }) }).use(i18n).mount(host);
    await nextTick();
}

const names = () => findAll('.palmares__name', host).map((node) => node.textContent);
const head = () => find('.palmares__head', host).textContent;
const choose = async (label: string) => {
    present(findAll('.palmares__sort', host).find((node) => node.textContent === label)).click();
    await nextTick();
};

describe('ProductPalmares', () => {
    it('is a region named Palmarès with no heading of its own', async () => {
        await mount();

        expect(find('section', host).getAttribute('aria-label')).toBe('Palmarès');
        expect(host.querySelector('h2')).toBeNull();
    });

    it('ranks by what was cashed, with the discount rate of a discounted product only', async () => {
        await mount();

        expect(names()).toEqual(['Aube', 'Brume']);
        const rows = findAll('.palmares__row', host);
        expect(find('.palmares__rate', present(rows[0])).textContent).toBe('');
        expect(find('.palmares__rate', present(rows[1])).textContent).toContain('25');
        expect(head()).toContain('Vendus');
        expect(head()).toContain('Remisés');
        expect(find('.palmares__legend', host).textContent).toContain('Laissé en remises');
    });

    it.each([
        ['Articles vendus', ['Brume', 'Aube'], true],
        ['Marge', ['Brume', 'Aube'], false],
        ['Remises', ['Brume', 'Aube'], false],
    ])('reorders by %s and renames the last column', async (label, order, legend) => {
        await mount();
        await choose(label);

        expect(names()).toEqual(order);
        expect(find('.palmares__head .palmares__figure', host).textContent).toBe(label);
        expect(host.querySelector('.palmares__legend') !== null).toBe(legend);
    });

    it('draws the full price and discounted legend for units', async () => {
        await mount();
        await choose('Articles vendus');

        expect(find('.palmares__legend', host).textContent).toContain('Au plein tarif');
        expect(find('.palmares__row .palmares__figure', host).textContent.trim()).toBe('9');
    });

    it('keeps one row control with its pressed state and no placeholder box', async () => {
        await mount();

        const controls = find('.palmares__row', host).querySelectorAll('button');
        expect(controls).toHaveLength(1);
        expect(present(controls[0]).getAttribute('aria-pressed')).toBe('false');
        expect(host.textContent).not.toContain('Choisissez un produit');
    });
});
