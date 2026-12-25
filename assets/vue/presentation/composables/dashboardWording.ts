import { formatMonth } from '../../i18n/useDate.ts';

export function monthName(month: number): string {
    return formatMonth(`2000-${String(month).padStart(2, '0')}`);
}
