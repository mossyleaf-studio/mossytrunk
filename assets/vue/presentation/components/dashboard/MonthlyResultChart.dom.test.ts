import { createApp, h, nextTick, ref, type App } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import dashboard from '../../../i18n/fr/dashboard.json';
import MonthlyResultChart from './MonthlyResultChart.vue';
import { toCents, type Cents } from '../../../domain/cents.ts';
import { find, findAll, textOf } from '../../domHarness.ts';
import type { Dashboard } from '../../../domain/dashboard.ts';

vi.mock('../../../i18n/index.ts', () => ({ t: (key: string) => key }));

let app: App;

afterEach(() => {
    app.unmount();
    document.body.innerHTML = '';
});

const none = toCents(0);

const monthOf = (month: number, result: Cents): Dashboard['months'][number] => ({
    month, result, turnover: result, commissions: none, commissionContributions: none, commissionCount: 0, orderCount: 0, grossSales: none, discounts: none,
    shipping: none, costOfGoods: none, supplies: none, consumedSupplies: none, channelCosts: none, expenses: none, donations: none, urssaf: none,
});

const year = (results: Record<number, number>): Dashboard['months'] => Array.from({ length: 12 }, (_, index) => monthOf(index + 1, toCents((results[index + 1] ?? 0) / 100)));

function mount(first: Dashboard['months']) {
    const months = ref(first);
    const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { dashboard } } });
    app = createApp({ render: () => h(MonthlyResultChart, { months: months.value }) }).use(i18n);
    app.mount(document.body.appendChild(document.createElement('div')));
    return async (next: Dashboard['months']) => {
        months.value = next;
        await nextTick();
    };
}

const slots = () => findAll('[role="listitem"]');
const amounts = () => findAll('.monthly-chart__value').map(textOf);

describe('the monthly result chart', () => {
    it('shows the months from the first to the last active one, with no amount for a month at zero', () => {
        mount(year({ 3: 5_000, 5: -2_000 }));

        expect(slots()).toHaveLength(3);
        expect(amounts()).toHaveLength(2);
        expect(findAll('.monthly-chart__bar', slots()[1])).toHaveLength(2);
    });

    it('keeps the detail box open when the same figures arrive again, and gives it the new ones', async () => {
        const show = mount(year({ 3: 5_000 }));
        find('[role="listitem"]').dispatchEvent(new Event('mouseenter'));
        await nextTick();

        await show(year({ 3: 5_000 }));
        expect(textOf(find('[role="tooltip"]'))).toContain('50.00');
        await show(year({ 3: 7_000 }));
        expect(textOf(find('[role="tooltip"]'))).toContain('70.00');
    });

    it('lets new bars grow only once the figures have changed', async () => {
        const show = mount(year({ 3: 5_000 }));
        expect(find('figure').classList.contains('monthly-chart--changed')).toBe(false);

        await show(year({ 3: 5_000, 4: 1_000 }));

        expect(find('figure').classList.contains('monthly-chart--changed')).toBe(true);
    });
});
