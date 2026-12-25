import { describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import { useSort } from './useSort.ts';

vi.stubGlobal('document', { body: { dataset: { locale: 'en' } } });

type Row = { name?: string | null | undefined; count?: number | null | undefined };

const items = ref<Row[]>([{ name: 'b', count: 2 }, { name: 'a', count: null }, { name: 'c', count: 5 }]);
const columns = { name: (item: Row) => item.name, count: (item: Row) => item.count };

describe('useSort', () => {
    it('sorts numbers descending by default, missing values last', () => {
        const { sorted } = useSort(items, columns, 'count');
        expect(sorted.value.map((item) => item.name)).toEqual(['c', 'b', 'a']);
    });

    it('sorts text ascending and flips the direction on a second click', () => {
        const { sorted, sortBy, ariaSort } = useSort(items, columns, 'count');
        sortBy('name');
        expect(sorted.value.map((item) => item.name)).toEqual(['a', 'b', 'c']);
        expect(ariaSort('name')).toBe('ascending');
        expect(ariaSort('count')).toBe('none');
        sortBy('name');
        expect(sorted.value.map((item) => item.name)).toEqual(['c', 'b', 'a']);
    });
});

describe('useSort missing values', () => {
    const names = (rows: { value: Row[] }) => rows.value.map((item) => item.name);
    const rows = ref<Row[]>([{ name: 'b' }, { name: null }, { name: 'a' }, { name: undefined }, { name: 'c' }]);
    const textColumns = { name: (item: Row) => item.name };

    it('puts missing text last when ascending', () => {
        const { sorted } = useSort(rows, textColumns, 'name', 'ascending');
        expect(names(sorted)).toEqual(['a', 'b', 'c', null, undefined]);
    });

    it('puts missing text last when descending', () => {
        const { sorted } = useSort(rows, textColumns, 'name', 'descending');
        expect(names(sorted)).toEqual(['c', 'b', 'a', null, undefined]);
    });

    it('puts missing numbers last when ascending and never compares to NaN', () => {
        const numbers = ref<Row[]>([{ name: 'x', count: null }, { name: 'y', count: 2 }, { name: 'z', count: undefined }, { name: 'w', count: 1 }]);
        const { sorted } = useSort(numbers, columns, 'count', 'ascending');
        expect(names(sorted)).toEqual(['w', 'y', 'x', 'z']);
    });
});
