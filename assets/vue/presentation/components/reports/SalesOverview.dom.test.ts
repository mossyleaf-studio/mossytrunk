import { createApp, h, nextTick, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import common from '../../../i18n/fr/common.json';
import reports from '../../../i18n/fr/reports.json';
import overview from '../../../i18n/fr/reports-overview.json';
import ui from '../../../i18n/fr/ui.json';
import SalesOverview from './SalesOverview.vue';
import { findAll, found } from '../../domHarness.ts';
import { toCents } from '../../../domain/cents.ts';
import type { ProductsReport } from '../../../domain/productReport.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let host: HTMLElement;
let app: App;

afterEach(() => {
    app.unmount();
    host.remove();
});

const report: ProductsReport = {
    period: { choice: 'year', from: '2030-01-01', to: '2030-12-31' },
    years: [],
    products: [],
    totals: { units: 7, discountedUnits: 2, gross: toCents(42), revenue: toCents(37), discount: toCents(5), margin: toCents(25), orders: 4, unknownCostRevenue: toCents(12) },
    categories: [
        { id: 'p', name: 'Print', units: 3, revenue: toCents(25), margin: toCents(13) },
        { id: 's', name: 'Sticker', units: 4, revenue: toCents(12), margin: toCents(12) },
    ],
    previous: { from: '2029-01-01', to: '2029-12-31', orders: 1, gross: toCents(6), revenue: toCents(6), discount: toCents(0), margin: toCents(6) },
};

async function mount(props: InstanceType<typeof SalesOverview>['$props']) {
    document.body.dataset['locale'] = 'fr';
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { common, reports, 'reports-overview': overview, ui } } });
    app = createApp({ render: () => h(SalesOverview, props) });
    app.use(i18n).mount(host);
    await nextTick();
}

const text = (node: Node) => (node.textContent ?? '').replace(/\s+/g, ' ').trim();
const figures = () => findAll('.sales-overview__figure', host).map(text);
const marks = () => findAll('.change-mark', host).map((mark) => [text(mark), mark.className.split('change-mark--')[1], mark.querySelector('svg') !== null]);
const rows = () => findAll('tbody tr, tfoot tr', host).map((row) => [...found(row, HTMLTableRowElement).cells].map(text));

describe('SalesOverview', () => {
    it('gives the five figures and their changes, a rising discount share being bad news', async () => {
        await mount({ report, sleeping: { cost: toCents(10), stockCost: toCents(85.5) } });

        expect(figures()).toEqual([
            'Marge25,00 €+19,00 €Taux de marge : 68 %−32,4 pt',
            'Encaissé37,00 €+31,00 €4 commandes',
            'Panier moyen9,25 €+3,25 €Articles par commande : 1,8',
            'Remises5,00 €12 % du plein tarif+11,9 pt29 % des articles vendus remisés',
            'Stock qui dort10,00 €12 % du coût du stock',
        ]);
        expect(marks()).toEqual([
            ['+19,00 €', 'good', true],
            ['−32,4 pt', 'bad', true],
            ['+31,00 €', 'good', true],
            ['+3,25 €', 'good', true],
            ['+11,9 pt', 'bad', true],
        ]);
    });

    it('splits the figures by category, their totals being the key figures', async () => {
        await mount({ report, sleeping: null });

        expect(rows()).toEqual([
            ['Print', '3', '25,00 €', '68 %', '13,00 €', '52 %', '52 %'],
            ['Sticker', '4', '12,00 €', '32 %', '12,00 €', '48 %', '100 %'],
            ['Total', '7', '37,00 €', '100 %', '25,00 €', '100 %', '68 %'],
        ]);
    });

    it('leaves out the comparison, the sleeping stock and the warning when there is nothing to tell', async () => {
        await mount({ report: { ...report, previous: null, totals: { ...report.totals, unknownCostRevenue: toCents(0) } }, sleeping: null });

        expect(marks()).toEqual([]);
        expect(figures()).toHaveLength(4);
        expect(text(host)).not.toContain('période précédente :');
        expect(text(host)).not.toContain('La marge est surestimée');
    });
});
