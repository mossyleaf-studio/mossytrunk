import { perLocale } from '../i18n/locale.js';
import { CURRENCY } from '../domain/cents.ts';

const perLocaleFormat = (options: Intl.NumberFormatOptions): (() => Intl.NumberFormat) => perLocale((locale: string) => new Intl.NumberFormat(locale, options));

const formatter = perLocaleFormat({ style: 'currency', currency: CURRENCY });
const dollarFormatter = perLocaleFormat({ style: 'currency', currency: 'USD' });
const signedFormatter = perLocaleFormat({ style: 'currency', currency: CURRENCY, signDisplay: 'exceptZero' });
const wholeFormatter = perLocaleFormat({ style: 'currency', currency: CURRENCY, maximumFractionDigits: 0 });
const symbolFormatter = perLocaleFormat({ style: 'currency', currency: CURRENCY, currencyDisplay: 'narrowSymbol' });
const rateFormatter = perLocaleFormat({ maximumFractionDigits: 6 });
const pointsFormatter = perLocaleFormat({ maximumFractionDigits: 1, signDisplay: 'exceptZero' });
const percentFormatters = new Map<number, () => Intl.NumberFormat>();

const withTrueMinus = (text: string): string => text.replace('-', '−');

export function formatCents(cents: number | null | undefined, currency: string = CURRENCY): string {
    return withTrueMinus((currency === 'USD' ? dollarFormatter() : formatter()).format((cents ?? 0) / 100));
}

export function formatWholeCents(cents: number | null | undefined): string {
    return withTrueMinus(wholeFormatter().format((cents ?? 0) / 100));
}

export function formatSignedCents(cents: number | null | undefined): string {
    return withTrueMinus(signedFormatter().format((cents ?? 0) / 100));
}

export const formatSignedPoints = (points: number): string => withTrueMinus(pointsFormatter().format(points));

export const formatRate = (rate: number): string => rateFormatter().format(rate);

function percentFormatter(digits: number): Intl.NumberFormat {
    let formatter = percentFormatters.get(digits);
    if (!formatter) {
        formatter = perLocaleFormat({ style: 'percent', maximumFractionDigits: digits });
        percentFormatters.set(digits, formatter);
    }
    return formatter();
}

export const currencySymbol = (): string => symbolFormatter().formatToParts(0).find((part) => part.type === 'currency')?.value ?? CURRENCY;

export function formatPercent(fraction: number, digits = 0): string {
    return withTrueMinus(percentFormatter(digits).format(fraction));
}

const contributionRateFormatter = perLocaleFormat({ style: 'percent', minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const formatContributionRate = (percent: number): string => contributionRateFormatter().format(percent / 100);

export function formatRatio(part: number, whole: number, digits = 0): string {
    return whole ? formatPercent(part / whole, digits) : '—';
}

export function useMoney() {
    return { currencySymbol, formatCents, formatWholeCents, formatSignedCents, formatPercent, formatRatio };
}
