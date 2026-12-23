import { describe, expect, it } from 'vitest';
import { useCombinations } from './useCombinations.ts';
import { holds, hasFormat } from './variantLabel.ts';

describe('useCombinations', () => {
    it('sells every combination of the formats and the variants, and lets one be unticked', () => {
        const { formats, options, labels, choices, combined } = useCombinations();
        formats.value = ['15x15', '8x8'];
        expect(labels.value).toEqual(['15x15', '8x8']);

        options.value = ['vert', 'rouge'];
        expect(combined.value).toBe(true);
        expect(labels.value).toEqual(['15x15 · vert', '15x15 · rouge', '8x8 · vert', '8x8 · rouge']);

        labels.value = choices.value.filter((label) => label !== '8x8 · rouge');
        expect(labels.value).toEqual(['15x15 · vert', '15x15 · rouge', '8x8 · vert']);
    });

    it('reads back what a product holds, unticked combinations and lone labels included', () => {
        const { formats, options, labels, reset } = useCombinations();

        reset(['8x8 · vert', '15x15 · rouge', 'A4'], ['15x15', '8x8', 'A4']);

        expect(formats.value).toEqual(['15x15', '8x8', 'A4']);
        expect(options.value).toEqual(['vert', 'rouge']);
        expect([...labels.value].sort()).toEqual(['15x15 · rouge', '8x8 · vert', 'A4']);
    });

    it('matches a part as well as a full label', () => {
        expect(holds('15x15 · Vert', 'vert')).toBe(true);
        expect(holds('15x15 · vert', '15x15 · vert')).toBe(true);
        expect(hasFormat('15x15 · vert', 'vert')).toBe(false);
        expect(hasFormat('15x15 · vert', '15X15')).toBe(true);
    });
});
