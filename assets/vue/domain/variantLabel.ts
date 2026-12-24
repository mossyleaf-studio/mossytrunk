const SEPARATOR = ' · ';

export const sameVariant = (a: string, b: string): boolean => a.trim().toLowerCase() === b.trim().toLowerCase();

export const compose = (format: string, option: string): string => `${format}${SEPARATOR}${option}`;

export const isCombination = (label: string): boolean => label.includes(SEPARATOR);

export function split(label: string, formats: string[]): [string | null, string | null] {
    const at = label.indexOf(SEPARATOR);
    if (at >= 0) return [label.slice(0, at), label.slice(at + SEPARATOR.length)];
    return formats.some((format) => sameVariant(format, label)) ? [label, null] : [null, label];
}

export function hasFormat(label: string, format: string): boolean {
    const prefix = compose(format.trim(), '');
    return sameVariant(label, format) || (label.length > prefix.length && sameVariant(label.slice(0, prefix.length), prefix));
}

export const holds = (label: string, part: string): boolean => sameVariant(label, part)
    || split(label, []).some((held) => held !== null && sameVariant(held, part));

export function partsOf(labels: string[], formats: string[], side: 0 | 1): string[] {
    const parts = labels.map((label) => split(label, formats)[side]).filter((part): part is string => part !== null);
    return parts.filter((part, index) => parts.findIndex((other) => sameVariant(other, part)) === index);
}
