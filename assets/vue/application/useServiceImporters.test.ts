import { ref, type Ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { useServiceImporters } from './useServiceImporters.ts';
import { present } from '../domain/present.ts';

vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => ({ load: vi.fn(), post: vi.fn(), put: vi.fn() }) }));
vi.mock('./useToast.ts', () => ({ useToast: () => ({ success: vi.fn(), warning: vi.fn() }) }));
vi.mock('../i18n/index.ts', () => ({ t: (key: string) => key }));

interface Found {
    service: { label: string };
    run: () => Promise<unknown>;
    importing: Ref<boolean>;
    items: Ref<unknown[]>;
}

const importersOf = (added: Ref<{ key: string; label: string }[]>) => {
    const { importers, importerOf } = useServiceImporters(added);
    return { importers, importerOf: importerOf as (service: { key: string }) => Found | undefined };
};

describe('useServiceImporters', () => {
    it('rebuilds the importer for a reloaded service and keeps its state', () => {
        const added = ref([{ key: 'sumup', label: 'SumUp' }]);
        const { importers, importerOf } = importersOf(added);
        const before = present(importerOf({ key: 'sumup' }));
        before.importing.value = true;

        added.value = [{ key: 'sumup', label: 'SumUp 2' }];
        const after = present(importerOf({ key: 'sumup' }));

        expect(importers.value).toHaveLength(1);
        expect(after.service.label).toBe('SumUp 2');
        expect(after.run).not.toBe(before.run);
        expect(after.importing).toBe(before.importing);
        expect(after.items).toBe(before.items);
    });

    it('finds no importer for a service that is not added', () => {
        const { importerOf } = importersOf(ref([]));
        expect(importerOf({ key: 'etsy' })).toBeUndefined();
    });
});
