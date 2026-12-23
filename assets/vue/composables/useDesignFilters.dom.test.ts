import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import type { Design, DesignBoard } from '../types/design.ts';
import { useDesignFilters } from './useDesignFilters.ts';

vi.mock('../i18n/index.js', () => ({ t: (key: string) => key }));

const design = (id: string, overrides: Partial<Design> = {}): Design => ({
    id,
    name: `Design ${id}`,
    notes: null,
    status: 'in_progress',
    current: true,
    readyToValidate: false,
    collection: null,
    validatedAt: null,
    adaptationsDone: 0,
    adaptationsTotal: 0,
    variants: [],
    archivedVariants: [],
    renditions: [],
    ...overrides,
});

const board = (designs: Design[]): DesignBoard => ({
    collections: [{ id: 'c1', name: 'Sous-bois', description: null, current: true, validated: false, readyToValidate: false, designs }],
    standalone: [],
});

const shown = (search: string, designs: Design[]) => {
    window.history.replaceState(null, '', `/designs${search}`);
    return useDesignFilters(ref(board(designs))).groups.value[0].shown.map((item) => item.id);
};

describe('useDesignFilters bench first', () => {
    beforeEach(() => window.history.replaceState(null, '', '/designs'));

    it('puts the designs on the bench before the ones set aside, keeping their order otherwise', () => {
        const designs = [design('a', { current: false }), design('b'), design('c', { current: false }), design('d')];

        expect(shown('', designs)).toEqual(['b', 'd', 'a', 'c']);
    });

    it('keeps a validated design and the ones set aside in their original order after the bench', () => {
        const designs = [design('a', { status: 'validated', current: false }), design('b', { current: false }), design('c')];

        expect(shown('?status=all', designs)).toEqual(['c', 'a', 'b']);
    });
});
