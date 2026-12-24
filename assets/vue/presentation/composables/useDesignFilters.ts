import { computed, type Ref } from 'vue';
import type { Design, DesignBoard, DesignCollection } from '../../domain/design.ts';
import { queryText } from '../../application/useQueryState.ts';
import { normalize } from './useSearch.ts';

interface Shelf {
    key: string;
    collection: DesignCollection | null;
    designs: Design[];
}

export const DESIGN_STATUSES = { open: 'open', validated: 'validated', all: 'all' };
export const DESIGN_SCOPES = { all: '', standalone: 'none' };

export const isValidated = (design: Design) => design.status === 'validated';
const onBench = (design: Design) => design.current && !isValidated(design);
const benchFirst = (a: Design, b: Design) => Number(onBench(b)) - Number(onBench(a));
const words = (design: Design, collection: DesignCollection | null) => normalize([design.name, collection?.name ?? '', ...design.renditions.map((rendition) => rendition.category.name)].join(' '));

export function useDesignFilters(board: Ref<DesignBoard | null>) {
    const search = queryText('q');
    const status = queryText('status', DESIGN_STATUSES.open);
    const scope = queryText('collection', DESIGN_SCOPES.all);

    const needle = computed(() => normalize(search.value.trim()));
    const searching = computed(() => needle.value !== '');
    const found = (design: Design, collection: DesignCollection | null) => !searching.value || words(design, collection).includes(needle.value);
    const hasStatus = (design: Design) => status.value === DESIGN_STATUSES.all || (status.value === DESIGN_STATUSES.validated) === isValidated(design);

    const rank = (collection: DesignCollection) => (collection.current ? 0 : collection.designs.some((design) => !isValidated(design)) ? 1 : 2);
    const shelves = computed(() => {
        if (!board.value) return [];
        const collections = [...board.value.collections].sort((a, b) => rank(a) - rank(b) || a.name.localeCompare(b.name));
        const all: Shelf[] = [
            ...collections.map((collection) => ({ key: collection.id, collection, designs: collection.designs })),
            { key: DESIGN_SCOPES.standalone, collection: null, designs: board.value.standalone },
        ];
        return all.map((shelf) => {
            const matching = shelf.designs.filter((design) => found(design, shelf.collection));
            return { ...shelf, matching, open: shelf.designs.filter((design) => !isValidated(design)).length };
        });
    });

    const activeScope = computed(() => (shelves.value.some((shelf) => shelf.key === scope.value) ? scope.value : DESIGN_SCOPES.all));
    const index = computed(() => shelves.value.filter((shelf) => !searching.value || shelf.matching.length > 0 || shelf.key === activeScope.value));
    const inScope = computed(() => shelves.value.filter((shelf) => activeScope.value === DESIGN_SCOPES.all || shelf.key === activeScope.value));
    const counts = computed(() => {
        const designs = inScope.value.flatMap((shelf) => shelf.matching);
        return {
            [DESIGN_STATUSES.open]: designs.filter((design) => !isValidated(design)).length,
            [DESIGN_STATUSES.validated]: designs.filter(isValidated).length,
            [DESIGN_STATUSES.all]: designs.length,
        };
    });
    const groups = computed(() => inScope.value
        .map((shelf) => ({ ...shelf, shown: shelf.matching.filter(hasStatus).sort(benchFirst) }))
        .filter((shelf) => activeScope.value !== DESIGN_SCOPES.all || shelf.shown.length > 0));
    const selected = computed(() => (activeScope.value === DESIGN_SCOPES.all ? null : groups.value[0] ?? null));
    const allDesigns = computed(() => [...(board.value?.collections.flatMap((collection) => collection.designs) ?? []), ...(board.value?.standalone ?? [])]);

    const reset = () => {
        search.value = '';
        status.value = DESIGN_STATUSES.open;
    };

    return { reset, search, status, scope, activeScope, searching, index, counts, groups, selected, allDesigns };
}
