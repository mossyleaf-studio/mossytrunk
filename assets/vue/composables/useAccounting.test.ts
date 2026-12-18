import { createI18n } from 'vue-i18n';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import en from '../i18n/en/accounting.json';
import fr from '../i18n/fr/accounting.json';

vi.stubGlobal('document', { body: { dataset: { locale: 'fr' } } });

const i18n = createI18n({ legacy: false, locale: 'fr', messages: { fr: { accounting: fr }, en: { accounting: en } } });

vi.mock('./useApi.ts', () => ({ useApi: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (...args: Parameters<typeof i18n.global.t>) => i18n.global.t(...args) }));

const { foldPeriods, periodNamed, periodOf } = await import('./useAccounting.ts');

const quarter = (index: number) => ({ periodicity: 'quarterly' as const, index, year: 2026, start: `2026-0${index * 3 - 2}-01` });
const month = (start: string) => ({ periodicity: 'monthly' as const, index: 1, year: 2026, start });

function inLocale(locale: 'fr' | 'en') {
    i18n.global.locale.value = locale;
    vi.stubGlobal('document', { body: { dataset: { locale } } });
}

describe('sentences about a period in French', () => {
    beforeEach(() => inLocale('fr'));

    const sentences = (period: ReturnType<typeof quarter>) => [
        i18n.global.t('accounting.toast.withdrawn', { period: periodOf(period) }),
        i18n.global.t('accounting.toast.declared', { period: periodOf(period) }),
        i18n.global.t('accounting.slip.label', { period: periodOf(period) }),
        i18n.global.t('accounting.slip.withdrawTitle', { period: periodOf(period) }),
    ];

    it('agrees a quarter', () => {
        expect(sentences(quarter(1))).toEqual([
            'Déclaration du 1er trimestre 2026 annulée.',
            'Déclaration du 1er trimestre 2026 marquée comme déclarée.',
            'Déclaration du 1er trimestre 2026',
            'Annuler la déclaration du 1er trimestre 2026 ?',
        ]);
        expect(periodOf(quarter(3))).toBe('du 3e trimestre 2026');
    });

    it('says de before a month and d\' before a vowel', () => {
        expect(periodOf(month('2026-05-01'))).toBe('de mai 2026');
        expect(periodOf(month('2026-04-01'))).toBe("d'avril 2026");
        expect(periodOf(month('2026-08-01'))).toBe("d'août 2026");
        expect(periodOf(month('2026-10-01'))).toBe("d'octobre 2026");
    });
});

describe('sentences about a period in English', () => {
    it('keeps the label as it was', () => {
        inLocale('en');
        expect(periodOf(quarter(1))).toBe('Q1 2026');
        expect(periodOf(month('2026-04-01'))).toBe('April 2026');
        expect(i18n.global.t('accounting.toast.withdrawn', { period: periodOf(quarter(1)) })).toBe('Declaration for Q1 2026 withdrawn.');
        expect(i18n.global.t('accounting.slip.withdrawTitle', { period: periodOf(month('2026-04-01')) })).toBe('Withdraw the declaration of April 2026?');
    });
});

describe('names of a period inside a sentence', () => {
    it('gives the month alone in French and the quarter with its article', () => {
        inLocale('fr');
        expect(periodNamed(month('2026-09-01'))).toBe('septembre');
        expect(periodNamed(quarter(1))).toBe('le 1er trimestre');
        expect(periodNamed(quarter(3))).toBe('le 3e trimestre');
    });

    it('gives the month and the short quarter in English', () => {
        inLocale('en');
        expect(periodNamed(month('2026-09-01'))).toBe('September');
        expect(periodNamed(quarter(3))).toBe('Q3');
    });
});

describe('folding the periods of a year', () => {
    const periods = (statuses: string[]) => statuses.map((status, position) => ({ key: String(position), status })) as unknown as Parameters<typeof foldPeriods>[0];
    const keys = (statuses: string[]) => foldPeriods(periods(statuses)).map((group) => group.map((period) => period.key));

    it('groups consecutive inactive or upcoming periods and nothing else', () => {
        expect(keys(['inactive', 'inactive', 'declared', 'declared', 'current', 'upcoming', 'upcoming', 'upcoming'])).toEqual([['0', '1'], ['2'], ['3'], ['4'], ['5', '6', '7']]);
    });

    it('keeps a single inactive or upcoming period alone', () => {
        expect(keys(['inactive', 'late', 'upcoming'])).toEqual([['0'], ['1'], ['2']]);
    });

    it('folds a year without activity into one group, and an empty year into none', () => {
        expect(keys(Array(12).fill('inactive'))).toEqual([Array.from({ length: 12 }, (_, index) => String(index))]);
        expect(keys([])).toEqual([]);
    });

    it('does not join inactive and upcoming periods', () => {
        expect(keys(['inactive', 'upcoming'])).toEqual([['0'], ['1']]);
    });
});
