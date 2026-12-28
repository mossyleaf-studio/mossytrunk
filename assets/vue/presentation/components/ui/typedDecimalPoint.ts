import { intlLocale } from '../../../i18n/locale.ts';

export function typedDecimalPoint(event: InputEvent): void {
    const input = event.target as HTMLInputElement;
    const typed = event.data ?? event.dataTransfer?.getData('text/plain') ?? '';
    const start = input.selectionStart ?? input.value.length;
    const end = input.selectionEnd ?? input.value.length;
    const next = input.value.slice(0, start) + typed + input.value.slice(end);
    if (!typed.includes('.') || !/^-?[\d\s]*\.\d*$/.test(next)) return;

    event.preventDefault();
    input.setRangeText(typed.replace('.', (1.5).toLocaleString(intlLocale()).charAt(1)), start, end, 'end');
    input.dispatchEvent(new Event('input'));
}
