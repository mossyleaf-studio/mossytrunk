import { intlLocale } from '../../../i18n/locale.ts';

const commaEntered = new WeakSet<HTMLInputElement>();
const thousandsGrouped = /^[1-9]\d{0,2}(,\d{3})+(\.\d*)?$/;

export function enteredText(input: HTMLInputElement): string {
    if (!commaEntered.has(input)) return input.value;
    const grouped = (part: string) => thousandsGrouped.test(part.replace(/[^\d.,]/g, ''));
    const text = input.value.replace(/[.,](?=[^\d.,]*$)/, '');
    if (grouped(text)) return text;
    const at = text.lastIndexOf(',');
    if (at !== -1 && grouped(text.slice(0, at))) return `${text.slice(0, at)}.${text.slice(at + 1)}`;

    return text.replaceAll(',', '.');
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

export function readComma(input: HTMLInputElement): void {
    input.value = enteredText(input);
    commaEntered.delete(input);
}

const readTarget = (event: Event) => { readComma(event.target as HTMLInputElement); };
const readingKeys = new Set(['Enter', 'ArrowUp', 'ArrowDown', 'PageUp', 'PageDown']);

export const decimalEntry = {
    onBeforeinput: readEntry,
    onBlurCapture: readTarget,
    onWheelCapture: readTarget,
    onKeydownCapture: (event: KeyboardEvent) => { if (readingKeys.has(event.key)) readTarget(event); },
};
