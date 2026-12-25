import { ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { useOrdersSync } from './useOrdersSync.ts';

const importers = ref<Array<{ service: unknown; run: () => Promise<unknown> }>>([]);

vi.mock('./useServiceImporters.ts', () => ({ useServiceImporters: () => ({ importers }) }));
vi.mock('../composables/useServices.ts', () => ({ isReady: () => true }));

describe('useOrdersSync', () => {
    it('reloads the lists and the services even when an importer throws', async () => {
        const reload = vi.fn(async () => {});
        const services = { added: ref([]), load: vi.fn(async () => {}) };
        importers.value = [
            { service: { key: 'a' }, run: vi.fn(async () => { throw new Error('Boom'); }) },
            { service: { key: 'b' }, run: vi.fn(async () => ({})) },
        ];
        const sync = useOrdersSync(services, [reload]);

        await expect(sync.sync()).rejects.toThrow('Boom');

        expect(reload).toHaveBeenCalledOnce();
        expect(services.load).toHaveBeenCalledOnce();
        expect(sync.syncing.value).toBe(false);
    });
});
