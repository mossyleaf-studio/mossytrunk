import { describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import type { AnalysisProduct, ProductsAnalysis } from '../../domain/productReport.ts';
import { useProductDecisions } from './useProductDecisions.ts';

vi.stubGlobal('document', { body: { dataset: { locale: 'en' } } });

const products = [
    { name: 'Étoile', categoryName: 'Prints', verdict: 'keep', margin: 100, units: 3 },
    { name: 'Badge', categoryName: 'Épingles', verdict: 'restock', margin: 300, units: 1 },
    { name: 'Card', categoryName: 'Prints', verdict: 'watch', margin: 200, units: 2 },
] as AnalysisProduct[];

function decisions(chosen: { verdict?: string; search?: string; sort?: string; dir?: string } = {}, current = true) {
    const choices = { verdict: ref(chosen.verdict ?? 'all'), search: ref(chosen.search ?? ''), sort: ref(chosen.sort ?? 'margin'), dir: ref(chosen.dir ?? 'desc') };
    const analysis = { period: { current }, products } as ProductsAnalysis;
    return { choices, ...useProductDecisions(() => analysis, choices) };
}

const names = ({ sorted }: ReturnType<typeof decisions>) => sorted.value.map((product) => product.name);

describe('useProductDecisions', () => {
    it('keeps the products of the chosen verdict', () => {
        expect(names(decisions({ verdict: 'restock' }))).toEqual(['Badge']);
    });

    it('searches the name and the category without accents', () => {
        expect(names(decisions({ search: ' etoile ' }))).toEqual(['Étoile']);
        expect(names(decisions({ search: 'epingles' }))).toEqual(['Badge']);
    });

    it('ignores the verdict once the period is over', () => {
        expect(names(decisions({ verdict: 'restock' }, false))).toEqual(['Badge', 'Card', 'Étoile']);
    });

    it.each(['unknown', 'valueOf'])('falls back to every verdict and the margin for %s', (unknown) => {
        const shown = decisions({ verdict: unknown, sort: unknown });

        expect(shown.verdict.value).toBe('all');
        expect(shown.ariaSort('margin')).toBe('descending');
        expect(names(shown)).toEqual(['Badge', 'Card', 'Étoile']);
    });

    it('writes the sort and its direction back to the choices', () => {
        const shown = decisions();
        shown.sortBy('units');
        shown.sortBy('units');

        expect([shown.choices.sort.value, shown.choices.dir.value]).toEqual(['units', 'asc']);
        expect(names(shown)).toEqual(['Badge', 'Card', 'Étoile']);
    });

    it('clears the search and the verdict', () => {
        const shown = decisions({ verdict: 'keep', search: 'card' });
        shown.resetFilters();

        expect([shown.choices.verdict.value, shown.choices.search.value]).toEqual(['all', '']);
    });
});
