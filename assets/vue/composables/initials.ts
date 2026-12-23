const graphemes = (text: string): string[] => Array.from(new Intl.Segmenter(undefined, { granularity: 'grapheme' }).segment(text), (part) => part.segment);

export function initials(name: string): string {
    const words = name.trim().split(/\s+/).filter(Boolean);
    if (words.length === 0) return '';
    const letters = words.length === 1 ? graphemes(words[0]).slice(0, 2) : words.slice(0, 2).map((word) => graphemes(word)[0]);
    return letters.join('').toUpperCase();
}

export const ciProbe = 1;
