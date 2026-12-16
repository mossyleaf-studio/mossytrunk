import { perLocale } from '../i18n/locale.js';

const BUSINESS_TIME_ZONE = 'Europe/Paris';

const dateFormatter = perLocale((locale) => new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeZone: BUSINESS_TIME_ZONE }));
const dateTimeFormatter = perLocale((locale) => new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short', timeZone: BUSINESS_TIME_ZONE }));

const daysFormatter = perLocale((locale) => new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }));

export function formatDays(days) {
    return daysFormatter().format(days);
}

export function formatDate(iso) {
    return iso ? dateFormatter().format(new Date(iso)) : '';
}

const dayFormatter = perLocale((locale) => new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: BUSINESS_TIME_ZONE }));
const timeFormatter = perLocale((locale) => new Intl.DateTimeFormat(locale, { timeStyle: 'short', timeZone: BUSINESS_TIME_ZONE }));

export function capitalize(text) {
    return text.charAt(0).toUpperCase() + text.slice(1);
}

export function formatDay(iso) {
    return capitalize(dayFormatter().format(new Date(iso)));
}

export function formatTime(iso) {
    return timeFormatter().format(new Date(iso));
}

const numericDayFormatter = perLocale((locale) => new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: BUSINESS_TIME_ZONE }));

export function formatNumericDay(iso) {
    return numericDayFormatter().format(new Date(iso));
}

export function formatDateSpan(from, to) {
    return to && to !== from ? `${formatDate(from)} → ${formatDate(to)}` : formatDate(from);
}

const monthFormatter = perLocale((locale) => new Intl.DateTimeFormat(locale, { month: 'short', timeZone: 'UTC' }));
const longMonthFormatter = perLocale((locale) => new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric', timeZone: 'UTC' }));
const monthStart = (month) => new Date(`${month.slice(0, 7)}-01T00:00:00Z`);

export function formatMonth(month) {
    return monthFormatter().format(monthStart(month));
}

export function formatLongMonth(month) {
    return longMonthFormatter().format(monthStart(month));
}

export function formatDateTime(iso) {
    return iso ? dateTimeFormatter().format(new Date(iso)) : '';
}

const relativeFormatter = perLocale((locale) => new Intl.RelativeTimeFormat(locale, { numeric: 'auto' }));

export function fromToday(isoDate) {
    const today = new Date();
    const todayUtc = Date.UTC(today.getFullYear(), today.getMonth(), today.getDate());
    const [year, month, day] = isoDate.split('-').map(Number);
    const days = Math.round((Date.UTC(year, month - 1, day) - todayUtc) / 86_400_000);
    return relativeFormatter().format(days, 'day');
}

export function nowForInput() {
    const now = new Date();
    now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
    return now.toISOString().slice(0, 16);
}

export function localDay(date = new Date()) {
    return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
}

const dayMonthFormatter = perLocale((locale) => new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', timeZone: 'UTC' }));

export function formatDayMonth(iso) {
    return dayMonthFormatter().format(new Date(iso));
}
