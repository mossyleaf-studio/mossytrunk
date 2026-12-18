import { perLocale } from '../i18n/locale.js';

const BUSINESS_TIME_ZONE = 'Europe/Paris';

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
const monthNameFormatter = perLocale((locale: string) => new Intl.DateTimeFormat(locale, { month: 'long', timeZone: 'UTC' }));
const longMonthFormatter = perLocale((locale: string) => new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric', timeZone: 'UTC' }));
const monthStart = (month: string) => new Date(`${month.slice(0, 7)}-01T00:00:00Z`);

export function formatMonth(month: string) {
    return monthFormatter().format(monthStart(month));
}

export function formatMonthName(month: string) {
    return monthNameFormatter().format(monthStart(month));
}

export function formatLongMonth(month: string) {
    return longMonthFormatter().format(monthStart(month));
}

export function formatDateTime(iso: string | null | undefined) {
    return iso ? dateTimeFormatter().format(new Date(iso)) : '';
}

const relativeFormatter = perLocale((locale: string) => new Intl.RelativeTimeFormat(locale, { numeric: 'auto' }));

const businessClock = new Intl.DateTimeFormat('en-CA', { timeZone: BUSINESS_TIME_ZONE, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });

function businessParts(now: Date): Record<string, string> {
    return Object.fromEntries(businessClock.formatToParts(now).map(({ type, value }) => [type, value]));
}

export function localDay(now = new Date()): string {
    const { year, month, day } = businessParts(now);
    return `${year}-${month}-${day}`;
}

export function nowForInput(now = new Date()): string {
    const { hour, minute } = businessParts(now);
    return `${localDay(now)}T${hour}:${minute}`;
}

export function fromToday(isoDate: string, now = new Date()): string {
    const days = Math.round((Date.parse(`${isoDate}T00:00:00Z`) - Date.parse(`${localDay(now)}T00:00:00Z`)) / 86_400_000);
    return relativeFormatter().format(days, 'day');
}

const dayMonthFormatter = perLocale((locale: string) => new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', timeZone: 'UTC' }));

export function formatDayMonth(iso: string) {
    return dayMonthFormatter().format(new Date(iso));
}
