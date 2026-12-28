import { intlLocale } from '../../../i18n/locale.ts';

const commaEntered = new WeakSet<HTMLInputElement>();
const thousandsGrouped = /^[1-9]\d{0,2}(,\d{3})+(\.\d*)?$/;

export function enteredText(input: HTMLInputElement): string {
    if (!commaEntered.has(input) || thousandsGrouped.test(input.value.replace(/[^\d.,]/g, ''))) return input.value;

    return input.value.replaceAll(',', '.');
}

function readEntry(event: InputEvent): void {
    const input = event.target as HTMLInputElement;
    const typed = event.data ?? event.dataTransfer?.getData('text/plain') ?? '';
    const decimal = (1.5).toLocaleString(intlLocale()).charAt(1);
    if (decimal === '.' && typed.includes(',')) commaEntered.add(input);
    if (decimal === '.' || !typed.includes('.')) return;

    event.preventDefault();
    const data = typed.replaceAll('.', decimal);
    if (!input.dispatchEvent(new InputEvent('beforeinput', { data, inputType: event.inputType, cancelable: true }))) return;
    input.setRangeText(data, input.selectionStart ?? input.value.length, input.selectionEnd ?? input.value.length, 'end');
    input.dispatchEvent(new InputEvent('input', { bubbles: true }));
}

function readComma(event: Event): void {
    const input = event.target as HTMLInputElement;
    input.value = enteredText(input);
    commaEntered.delete(input);
}

export const decimalEntry = {
    onBeforeinput: readEntry,
    onBlurCapture: readComma,
    onKeydownCapture: (event: KeyboardEvent) => { if (event.key === 'Enter') readComma(event); },
};
