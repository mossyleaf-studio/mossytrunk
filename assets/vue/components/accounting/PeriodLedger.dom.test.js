import { createApp, h, nextTick } from 'vue';
import { createI18n } from 'vue-i18n';
import { afterEach, describe, expect, it, vi } from 'vitest';
import fr from '../../i18n/fr/accounting.json';
import PeriodLedger from './PeriodLedger.vue';

const i18n = createI18n({ legacy: false, locale: 'fr', missingWarn: false, fallbackWarn: false, messages: { fr: { accounting: fr } } });

vi.mock('../../i18n/index.js', () => ({ t: (...args) => i18n.global.t(...args) }));

document.body.dataset.locale = 'fr';

const month = (index, status, turnover = 0) => ({
    key: `2026-${String(index).padStart(2, '0')}`,
    periodicity: 'monthly',
    year: 2026,
    index,
    start: `2026-${String(index).padStart(2, '0')}-01`,
    status,
    turnover,
});

const year = (statuses) => statuses.map((status, position) => month(position + 1, status, status === 'declared' ? 125000 : 0));

let host;
let selected;

afterEach(() => host.remove());

async function mountLedger(periods, selectedKey = null) {
    host = document.createElement('div');
    document.body.append(host);
    selected = [];
    createApp({ render: () => h(PeriodLedger, { periods, selectedKey, onSelect: (period) => selected.push(period.key) }) }).use(i18n).mount(host);
    await nextTick();
}

const folds = () => [...host.querySelectorAll('.period-ledger__fold')].map((cell) => cell.textContent.trim());
const buttons = () => [...host.querySelectorAll('button')];

describe('PeriodLedger', () => {
    it('folds consecutive months before the activity into one muted cell that cannot be clicked', async () => {
        await mountLedger(year(['inactive', 'inactive', 'inactive', 'declared', 'late', 'due', 'current', ...Array(5).fill('upcoming')]));

        expect(folds()).toEqual(["Janv. → mars · Avant l'activité", 'Août → déc. · À venir']);
        expect(buttons()).toHaveLength(4);
    });

    it('keeps a single idle period as its own muted cell', async () => {
        await mountLedger(year(['inactive', 'declared', 'declared', 'declared', 'declared', 'declared', 'declared', 'declared', 'declared', 'declared', 'current', 'upcoming']));

        expect(folds()).toEqual([]);
        const [first, , , , , , , , , , , last] = buttons();
        expect(first.classList.contains('period-ledger__cell--muted')).toBe(true);
        expect(last.classList.contains('period-ledger__cell--muted')).toBe(true);
        expect(buttons()).toHaveLength(12);
    });

    it('folds a whole year without activity into one cell', async () => {
        await mountLedger(year(Array(12).fill('inactive')));

        expect(folds()).toEqual(["Janv. → déc. · Avant l'activité"]);
        expect(buttons()).toHaveLength(0);
    });

    it('does not fold periods of different statuses together', async () => {
        await mountLedger(year(['inactive', 'inactive', 'upcoming', 'upcoming']));

        expect(folds()).toEqual(["Janv. → févr. · Avant l'activité", 'Mars → avr. · À venir']);
    });

    it('shows the short label, the whole-euro amount and a status pill on a cell', async () => {
        await mountLedger(year(['declared', 'late']));

        const [declared, late] = buttons();
        expect(declared.querySelector('.period-ledger__label').textContent).toBe('janv.');
        expect(declared.querySelector('.period-ledger__amount').textContent).toMatch(/^1\s250\s€$/);
        expect(declared.querySelector('.status-badge--success').textContent.trim()).toBe('Déclarée');
        expect(late.querySelector('.status-badge--danger').textContent.trim()).toBe('En retard');
    });

    it('announces the selected period and selects on click', async () => {
        await mountLedger(year(['declared', 'late']), '2026-02');

        const [declared, late] = buttons();
        expect(declared.getAttribute('aria-pressed')).toBe('false');
        expect(late.getAttribute('aria-pressed')).toBe('true');
        declared.click();
        expect(selected).toEqual(['2026-01']);
    });

    it('marks the folded cell that holds the selected period', async () => {
        await mountLedger(year(['inactive', 'inactive', 'declared', 'late']), '2026-01');

        const [fold] = host.querySelectorAll('.period-ledger__fold');
        expect(fold.getAttribute('aria-current')).toBe('true');
        expect(fold.classList.contains('period-ledger__fold--selected')).toBe(true);
        expect(buttons().every((button) => button.getAttribute('aria-pressed') === 'false')).toBe(true);
    });

    it('does not mark a fold when the selection is elsewhere', async () => {
        await mountLedger(year(['inactive', 'inactive', 'declared', 'late']), '2026-03');

        expect(host.querySelector('.period-ledger__fold').hasAttribute('aria-current')).toBe(false);
    });

    it('lists the quarters of a quarterly year', async () => {
        const quarters = [1, 2, 3, 4].map((index) => ({ ...month(index, index < 3 ? 'inactive' : 'current'), periodicity: 'quarterly', key: `2026-T${index}` }));
        await mountLedger(quarters.map((quarter, position) => (position === 3 ? { ...quarter, status: 'upcoming' } : quarter)));

        expect(folds()).toEqual(["T1 → T2 · Avant l'activité"]);
        expect(buttons().map((button) => button.querySelector('.period-ledger__label').textContent)).toEqual(['T3', 'T4']);
    });
});
