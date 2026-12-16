import { describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import { useSort } from './useSort.js';

vi.stubGlobal('document', { body: { dataset: { locale: 'en' } } });

const items = ref([{ name: 'b', count: 2 }, { name: 'a', count: null }, { name: 'c', count: 5 }]);
const columns = { name: (item) => item.name, count: (item) => item.count };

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
