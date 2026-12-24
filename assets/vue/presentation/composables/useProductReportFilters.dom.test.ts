import { beforeEach, describe, expect, it } from 'vitest';
import { useProductReportFilters } from './useProductReportFilters.ts';

const open = (search: string) => window.history.replaceState(null, '', `/reports/products${search}`);

describe('useProductReportFilters', () => {
    beforeEach(() => open(''));

    it('starts from the defaults', () => {
        const filters = useProductReportFilters();

        expect([filters.verdict.value, filters.search.value, filters.sort.value, filters.dir.value, filters.stockSort.value]).toEqual(['all', '', 'margin', 'desc', 'shortest']);
    });

    it('reads the scoped names', () => {
        open('?decisionsVerdict=discontinue&decisionsSearch=rose&decisionsSort=units&decisionsDir=asc');
        const filters = useProductReportFilters();

        expect([filters.verdict.value, filters.search.value, filters.sort.value, filters.dir.value]).toEqual(['discontinue', 'rose', 'units', 'asc']);
    });

    it('still reads the names of a saved link and moves them to the scoped ones', async () => {
        open('?verdict=discontinue&q=rose&sort=units&dir=asc');
        const filters = useProductReportFilters();
        await Promise.resolve();

        expect([filters.verdict.value, filters.search.value, filters.sort.value, filters.dir.value]).toEqual(['discontinue', 'rose', 'units', 'asc']);
        const params = new URLSearchParams(window.location.search);
        expect(params.get('decisionsVerdict')).toBe('discontinue');
        expect(params.get('decisionsSearch')).toBe('rose');
        expect(params.has('verdict') || params.has('q') || params.has('sort') || params.has('dir')).toBe(false);
    });

    it('prefers the scoped name over the old one', () => {
        open('?decisionsSort=units&sort=name');

        expect(useProductReportFilters().sort.value).toBe('units');
    });
});
