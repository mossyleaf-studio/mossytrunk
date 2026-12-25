import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import common from '../../../i18n/fr/common.json';
import reports from '../../../i18n/fr/reports.json';
import overview from '../../../i18n/fr/reports-overview.json';
import ui from '../../../i18n/fr/ui.json';
import SalesOverview from './SalesOverview.vue';

vi.mock('../../../i18n/index.js', () => ({ t: (key) => key }));

let host;
let app;

afterEach(() => {
    app.unmount();
    host.remove();
});

const report = {
    totals: { units: 7, discountedUnits: 2, gross: 4200, revenue: 3700, discount: 500, margin: 2500, orders: 4, unknownCostRevenue: 1200 },
    categories: [
        { id: 'p', name: 'Print', units: 3, revenue: 2500, margin: 1300 },
        { id: 's', name: 'Sticker', units: 4, revenue: 1200, margin: 1200 },
    ],
    previous: { from: '2029-01-01', to: '2029-12-31', orders: 1, gross: 600, revenue: 600, discount: 0, margin: 600 },
};

async function mount(props) {
    document.body.dataset.locale = 'fr';
    host = document.createElement('div');
    document.body.append(host);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { common, reports, 'reports-overview': overview, ui } } });
    app = createApp({ render: () => h(SalesOverview, props) });
    app.use(i18n).mount(host);
    await nextTick();
}

const text = (node) => node.textContent.replace(/\s+/g, ' ').trim();
const figures = () => [...host.querySelectorAll('.sales-overview__figure')].map(text);
const marks = () => [...host.querySelectorAll('.change-mark')].map((mark) => [text(mark), mark.className.split('change-mark--')[1], mark.querySelector('svg') !== null]);
const rows = () => [...host.querySelectorAll('tbody tr, tfoot tr')].map((row) => [...row.cells].map(text));

describe('SalesOverview', () => {
    it('gives the five figures and their changes, a rising discount share being bad news', async () => {
        await mount({ report, sleeping: { cost: 1000, stockCost: 8550 } });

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
        await mount({ report: { ...report, previous: null, totals: { ...report.totals, unknownCostRevenue: 0 } }, sleeping: null });

        expect(marks()).toEqual([]);
        expect(figures()).toHaveLength(4);
        expect(text(host)).not.toContain('période précédente :');
        expect(text(host)).not.toContain('La marge est surestimée');
    });
});
