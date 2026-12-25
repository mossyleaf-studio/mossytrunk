const graphemes = (text: string): string[] => Array.from(new Intl.Segmenter(undefined, { granularity: 'grapheme' }).segment(text), (part) => part.segment);

export function initials(name: string): string {
    const words = name.trim().split(/\s+/).filter(Boolean);
    const [first, second] = words;
    if (first === undefined) return '';
    const letters = second === undefined ? graphemes(first).slice(0, 2) : [first, second].map((word) => graphemes(word)[0]);
    return letters.join('').toUpperCase();
}
