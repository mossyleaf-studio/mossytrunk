import { intlLocale, perLocale } from './locale.ts';
import { BUSINESS_TIME_ZONE, daysBetween, localDay } from '../domain/days.ts';

const dateFormatter = perLocale((locale: string) => new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeZone: BUSINESS_TIME_ZONE }));
const dateTimeFormatter = perLocale((locale: string) => new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short', timeZone: BUSINESS_TIME_ZONE }));

const daysFormatter = perLocale((locale: string) => new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }));

export function formatDays(days: number) {
    return daysFormatter().format(days);
}

export function formatDate(iso: string | null | undefined) {
    return iso ? dateFormatter().format(new Date(iso)) : '';
}

const dayFormatter = perLocale((locale: string) => new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: BUSINESS_TIME_ZONE }));
const timeFormatter = perLocale((locale: string) => new Intl.DateTimeFormat(locale, { timeStyle: 'short', timeZone: BUSINESS_TIME_ZONE }));

export function capitalize(text: string) {
    return text.charAt(0).toUpperCase() + text.slice(1);
}

export function formatDay(iso: string) {
    return capitalize(dayFormatter().format(new Date(iso)));
}

export function formatTime(iso: string) {
    return timeFormatter().format(new Date(iso));
}

const numericDayFormatter = perLocale((locale: string) => new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: BUSINESS_TIME_ZONE }));

export function formatNumericDay(iso: string) {
    return numericDayFormatter().format(new Date(iso));
}

export function formatDateSpan(from: string, to?: string | null) {
    return to && to !== from ? `${formatDate(from)} → ${formatDate(to)}` : formatDate(from);
}

const monthFormatter = perLocale((locale: string) => new Intl.DateTimeFormat(locale, { month: 'short', timeZone: 'UTC' }));
const longMonthFormatter = perLocale((locale: string) => new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric', timeZone: 'UTC' }));
const monthStart = (month: string) => new Date(`${month.slice(0, 7)}-01T00:00:00Z`);

export function formatMonth(month: string) {
    return monthFormatter().format(monthStart(month));
}

export function formatLongMonth(month: string) {
    return longMonthFormatter().format(monthStart(month));
}

export function formatDateTime(iso: string | null | undefined) {
    return iso ? dateTimeFormatter().format(new Date(iso)) : '';
}

const relativeFormatter = perLocale((locale: string) => new Intl.RelativeTimeFormat(locale, { numeric: 'auto' }));

export function fromToday(isoDate: string, now?: Date): string {
    return relativeFormatter().format(daysBetween(localDay(now), isoDate), 'day');
}

const dayMonthFormatter = perLocale((locale: string) => new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', timeZone: 'UTC' }));

export function formatDayMonth(iso: string) {
    return dayMonthFormatter().format(new Date(iso));
}

export function formatDayRange(from: string, to: string) {
    return dayMonthFormatter().formatRange(new Date(from), new Date(to));
}

const monthNameFormatter = perLocale((locale: string) => new Intl.DateTimeFormat(locale, { month: 'long', timeZone: 'UTC' }));

export function formatMonthName(iso: string) {
    return monthNameFormatter().format(new Date(iso));
}

export function formatDateRange(from: string, to: string) {
    return dateFormatter().formatRange(new Date(from), new Date(to));
}

const longDayFormatter = perLocale((locale: string) => new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', timeZone: 'UTC' }));

export function formatLongDay(iso: string) {
    const formatter = longDayFormatter();
    const text = formatter.format(new Date(iso));

    return formatter.resolvedOptions().locale.startsWith('fr') ? text.replace(/^1 /, '1er ') : text;
}

const shortDayFormatters = {
    short: perLocale((locale: string) => new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', timeZone: 'UTC' })),
    shortYear: perLocale((locale: string) => new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })),
    long: perLocale((locale: string) => new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', timeZone: 'UTC' })),
    longYear: perLocale((locale: string) => new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' })),
};

export function formatNearDay(iso: string, today: string, month: 'short' | 'long' = 'short') {
    const yearFrom = (years: number) => `${Number(today.slice(0, 4)) + years}${today.slice(4)}`;
    const near = iso > yearFrom(-1) && iso < yearFrom(1);
    const french = intlLocale().startsWith('fr');

    return shortDayFormatters[near ? month : `${month}Year` as const]().formatToParts(new Date(iso))
        .map(({ type, value }) => (french && type === 'day' && value === '1' ? '1er' : value))
        .join('');
}
