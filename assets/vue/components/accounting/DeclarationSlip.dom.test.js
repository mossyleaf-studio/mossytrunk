import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import fr from '../../i18n/fr/accounting.json';
import DeclarationSlip from './DeclarationSlip.vue';

const i18n = createI18n({
    legacy: false,
    locale: 'fr',
    missingWarn: false,
    fallbackWarn: false,
    messages: { fr: { accounting: fr, orders: { payment: { card: 'Carte', cash: 'Espèces', mixed: 'Mixte' } } } },
});

vi.mock('../../i18n/index.js', () => ({ t: (...args) => i18n.global.t(...args) }));

document.body.dataset.locale = 'fr';

const period = (overrides = {}) => ({
    key: '2026-09',
    periodicity: 'monthly',
    year: 2026,
    index: 9,
    start: '2026-09-01',
    end: '2026-09-30',
    deadline: '2026-10-31',
    turnover: 120000,
    orderCount: 8,
    contribution: 15360,
    status: 'late',
    declaredTurnover: null,
    declaredAt: null,
    payments: { card: 80000, cash: 40000 },
    ...overrides,
});

let host;
let emitted;

afterEach(() => host.remove());

async function mountSlip(overrides = {}) {
    host = document.createElement('div');
    document.body.append(host);
    emitted = [];
    createApp({
        render: () => h(DeclarationSlip, {
            period: period(overrides),
            rate: 12.8,
            onDeclare: () => emitted.push('declare'),
            onWithdraw: () => emitted.push('withdraw'),
        }),
    }).use(i18n).mount(host);
    await nextTick();
}

const text = (selector) => host.querySelector(selector)?.textContent.replace(/\s+/g, ' ').trim();
const buttonLabels = () => [...host.querySelectorAll('button')].map((button) => button.textContent.trim());

describe('DeclarationSlip', () => {
    it('puts the period and its deadline on the left and the amount on the right, the deadline in danger only when late', async () => {
        await mountSlip();

        expect(text('.declaration-slip__period')).toBe('Septembre 2026');
        expect(text('.declaration-slip__deadline')).toMatch(/^À déclarer avant le 31 oct\. 2026 · /);
        expect(host.querySelector('.declaration-slip__deadline--late')).not.toBeNull();
        expect(text('.declaration-slip__box')).toBe('Ventes de marchandises (BIC)');
        expect(host.querySelector('.declaration-slip__line')).toBeNull();
    });

    it('leaves the deadline neutral while the period is not late', async () => {
        await mountSlip({ status: 'due' });

        expect(host.querySelector('.declaration-slip__deadline--late')).toBeNull();
    });

    it('splits the turnover by payment method when there are two or more', async () => {
        await mountSlip();

        expect(text('[aria-label="Répartition par moyen de paiement"]')).toContain('Carte');
        expect(text('[aria-label="Répartition par moyen de paiement"]')).toContain('Espèces');
    });

    it('shows no split with a single payment method', async () => {
        await mountSlip({ payments: { card: 120000 } });

        expect(host.querySelector('[aria-label="Répartition par moyen de paiement"]')).toBeNull();
    });

    it('names the month in the declare button and emits on click', async () => {
        await mountSlip({ status: 'due' });

        expect(buttonLabels()).toEqual(['Marquer septembre comme déclaré']);
        host.querySelector('button').click();
        expect(emitted).toEqual(['declare']);
    });

    it('names a quarter in the declare button', async () => {
        await mountSlip({ periodicity: 'quarterly', index: 3, key: '2026-T3' });

        expect(buttonLabels()).toEqual(['Marquer le 3e trimestre comme déclaré']);
    });

    it('warns when the amount changed after declaring and offers both actions', async () => {
        await mountSlip({ status: 'changed', declaredTurnover: 100000, declaredAt: '2026-10-05T10:00:00Z' });

        expect(text('.declaration-slip__notice')).toContain('Déclaré 1 000,00 €');
        expect(buttonLabels()).toEqual(['Annuler la déclaration', 'Marquer septembre comme déclaré']);
    });

    it('lets a declared period be withdrawn but not declared again', async () => {
        await mountSlip({ status: 'declared', declaredTurnover: 120000, declaredAt: '2026-10-05T10:00:00Z' });

        expect(text('.declaration-slip__done')).toContain('Déclarée le');
        expect(buttonLabels()).toEqual(['Annuler la déclaration']);
    });

    it.each([
        ['current', 'La période n\'est pas terminée'],
        ['inactive', 'précède la première vente'],
    ])('says why a %s period cannot be declared', async (status, hint) => {
        await mountSlip({ status });

        expect(text('.declaration-slip__hint')).toContain(hint);
        expect(buttonLabels()).toEqual([]);
    });

    it('asks to declare 0 when a finished period has no sale', async () => {
        await mountSlip({ status: 'due', turnover: 0, orderCount: 0, contribution: 0, payments: {} });

        expect(text('.declaration-slip__hint')).toContain('Aucune vente');
        expect(buttonLabels()).toEqual(['Marquer septembre comme déclaré']);
    });
});
