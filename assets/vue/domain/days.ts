const DAY = 86_400_000;

export const BUSINESS_TIME_ZONE = 'Europe/Paris';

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

export const daysBetween = (from: string, to: string): number => Math.round((Date.parse(to) - Date.parse(from)) / DAY);

export const addDays = (day: string, days: number): string => new Date(Date.parse(day) + days * DAY).toISOString().slice(0, 10);
