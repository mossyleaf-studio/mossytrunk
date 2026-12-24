import { describe, expect, it } from 'vitest';
import { useCombinations } from './useCombinations.ts';
import { holds, hasFormat } from '../domain/variantLabel.ts';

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

    it('replaces the bare formats of a product by their combinations when a first variant is typed', () => {
        const { options, labels, reset } = useCombinations();
        reset(['A5', 'A4'], ['A5', 'A4', 'A3']);

        options.value = ['vert'];

        expect(labels.value).toEqual(['A5 · vert', 'A4 · vert']);
    });

    it('drops the combinations of a variant that is removed or replaced', () => {
        const { options, labels, reset } = useCombinations();
        reset(['A5 · vert', 'A5 · rouge', 'A4 · vert', 'A4 · rouge'], ['A5', 'A4']);

        options.value = ['vert'];
        expect(labels.value).toEqual(['A5 · vert', 'A4 · vert']);

        options.value = ['bleu'];
        expect(labels.value).toEqual(['A5 · bleu', 'A4 · bleu']);

        options.value = [];
        expect(labels.value).toEqual(['A5', 'A4']);
    });

    it('offers every declared variant with a format, the ones not held unticked until a new format is picked', () => {
        const { formats, labels, choices, reset } = useCombinations();
        reset(['A5 · vert'], ['A5', 'A4'], ['vert', 'rouge']);

        expect(choices.value).toEqual(['A5 · vert', 'A5 · rouge']);
        expect(labels.value).toEqual(['A5 · vert']);

        formats.value = ['A5', 'A4'];
        expect(labels.value).toEqual(['A5 · vert', 'A4 · vert', 'A4 · rouge']);
    });

    it('sells only the variants held when there is no format', () => {
        const { options, labels, reset } = useCombinations();

        reset(['vert'], [], ['vert', 'rouge']);

        expect(options.value).toEqual(['vert']);
        expect(labels.value).toEqual(['vert']);
    });

    it('matches a part as well as a full label', () => {
        expect(holds('15x15 · Vert', 'vert')).toBe(true);
        expect(holds('15x15 · vert', '15x15 · vert')).toBe(true);
        expect(hasFormat('15x15 · vert', 'vert')).toBe(false);
        expect(hasFormat('15x15 · vert', '15X15')).toBe(true);
    });
});
