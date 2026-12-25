import { describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import { createImporter } from './useImport.ts';
import { ApiError } from '../infrastructure/http.ts';

vi.mock('../infrastructure/useApi.ts', () => ({ useApi: vi.fn() }));
vi.mock('../i18n/useDate.ts', () => ({ formatDate: (value: string) => value }));
vi.mock('../application/useToast.ts', () => ({ useToast: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (key: string, value: unknown) => `${key}:${typeof value === 'object' ? (value as { parts: string }).parts : value}` }));

describe('createImporter', () => {
    it('mentions the sales skipped for incomplete data in the summary', async () => {
        const report = { label: 'SumUp', ordersImported: 2, ordersAlreadyImported: 0, productsCreated: 0, categoriesCreated: 0, feesUpdated: 0, ordersCancelled: 0, ordersWaitingForItems: 0, salesUnreadable: 2, ordersWithoutEvent: 0, salesWithoutItems: 0, datesWithoutEvent: [], refused: [] };
        const toast = { success: vi.fn(), error: vi.fn(), warning: vi.fn() };
        const api = { post: vi.fn().mockResolvedValue(report), load: vi.fn(), put: vi.fn() };

        await createImporter({ key: 'sumup' }, api, toast).run();

        expect(toast.success.mock.calls[0][0]).toContain('import.summary.salesUnreadable:2');
    });

    it('mentions the links dropped in the summary', async () => {
        const report = { label: 'SumUp', ordersImported: 1, ordersAlreadyImported: 0, productsCreated: 0, categoriesCreated: 0, feesUpdated: 0, ordersCancelled: 0, ordersWaitingForItems: 0, salesUnreadable: 0, linksDropped: 1, ordersWithoutEvent: 0, salesWithoutItems: 0, datesWithoutEvent: [], refused: [] };
        const toast = { success: vi.fn(), error: vi.fn(), warning: vi.fn() };
        const api = { post: vi.fn().mockResolvedValue(report), load: vi.fn(), put: vi.fn() };

        await createImporter({ key: 'sumup' }, api, toast).run();

        expect(toast.success.mock.calls[0][0]).toContain('import.summary.linksDropped:1');
    });

    it('keeps the import report and warns when only the reload of the items fails', async () => {
        const report = { label: 'SumUp', ordersImported: 1, ordersAlreadyImported: 0, productsCreated: 0, categoriesCreated: 0, feesUpdated: 0, ordersCancelled: 0, ordersWaitingForItems: 0, salesUnreadable: 0, ordersWithoutEvent: 0, salesWithoutItems: 0, datesWithoutEvent: [], refused: [] };
        const toast = { success: vi.fn(), error: vi.fn(), warning: vi.fn() };
        const api = { post: vi.fn().mockResolvedValue(report), load: vi.fn().mockRejectedValue(new Error('Offline')), put: vi.fn() };
        const importer = createImporter({ key: 'sumup' }, api, toast);

        expect(await importer.run()).toBe(report);

        expect(importer.problem.value).toBeNull();
        expect(toast.warning).toHaveBeenCalledWith('import.itemsNotRefreshed:undefined');
        expect(importer.importing.value).toBe(false);
    });

    it('lists the refused sales, even when nothing else is wrong', async () => {
        const report = { label: 'SumUp', ordersImported: 1, ordersAlreadyImported: 0, productsCreated: 0, categoriesCreated: 0, feesUpdated: 0, ordersCancelled: 0, ordersWaitingForItems: 0, salesUnreadable: 0, ordersWithoutEvent: 0, salesWithoutItems: 0, datesWithoutEvent: [], refused: [{ reference: 'BAD', placedAt: '2030-03-14T10:00:00+00:00', reason: 'No' }] };
        const toast = { success: vi.fn(), error: vi.fn(), warning: vi.fn() };
        const api = { post: vi.fn().mockResolvedValue(report), load: vi.fn(), put: vi.fn() };
        const importer = createImporter({ key: 'sumup' }, api, toast);

        await importer.run();

        expect(toast.success.mock.calls[0][0]).toContain('import.summary.salesRefused:1');
        expect(importer.problem.value?.message).toBe('import.problem.salesRefused:1');
        expect(importer.problem.value?.refused).toMatchObject([{ reference: 'BAD', reason: 'No' }]);
    });

    it('reports the failure of the import itself', async () => {
        const toast = { success: vi.fn(), error: vi.fn(), warning: vi.fn() };
        const api = { post: vi.fn().mockRejectedValue(new Error('Refused')), load: vi.fn(), put: vi.fn() };
        const importer = createImporter({ key: 'sumup' }, api, toast);

        expect(await importer.run()).toBeNull();

        expect(importer.problem.value).toEqual({ message: 'Refused', dates: [], refused: [] });
        expect(api.load).not.toHaveBeenCalled();
    });

    it('toasts the sign-in link when the import fails on an expired session', async () => {
        const toast = { success: vi.fn(), warning: vi.fn(), error: vi.fn() };
        const api = { post: vi.fn().mockRejectedValue(new ApiError('', 401, [], 'sessionExpired')), load: vi.fn(), put: vi.fn() };

        const importer = createImporter({ key: 'sumup' }, api, toast);
        await importer.run();

        expect(toast.error).toHaveBeenCalledWith('common.sessionExpired:undefined', { href: '/login', label: 'common.signIn:undefined' });
        expect(importer.problem.value).toEqual({ message: 'common.sessionExpired:undefined', dates: [], refused: [] });
    });

    it('ignores a run started while another is pending', async () => {
        let finish: (report: unknown) => void = () => {};
        const api = { post: vi.fn(() => new Promise((resolve) => { finish = resolve; })), load: vi.fn(), put: vi.fn() };
        const importer = createImporter({ key: 'sumup' }, api, { success: vi.fn(), error: vi.fn(), warning: vi.fn() });

        const first = importer.run();
        expect(await importer.run()).toBeNull();
        finish({ label: 'SumUp', ordersImported: 0, ordersAlreadyImported: 0, ordersWithoutEvent: 0, salesWithoutItems: 0, datesWithoutEvent: [], refused: [] });
        await first;

        expect(api.post).toHaveBeenCalledOnce();
    });

    it('marks an item outside the catalogue instead of linking products and settles it', () => {
        const api = { post: vi.fn(), load: vi.fn(), put: vi.fn() };
        const item = { id: 'a', externalRef: 'a', label: 'Mug', variation: null, components: [], outsideCatalogue: false, seenAt: '' };
        const importer = createImporter({ key: 'etsy' }, api, { success: vi.fn(), error: vi.fn(), warning: vi.fn() }, { items: ref([item, { ...item, id: 'b', outsideCatalogue: true }]) });

        importer.link('a', [], true);
        importer.link('b', [{ productId: 'p', variant: null, quantity: 1 }]);

        expect(api.put.mock.calls).toEqual([
            ['/api/services/etsy/items/a/outside-catalogue', undefined],
            ['/api/services/etsy/items/b', { lines: [{ productId: 'p', variant: null, quantity: 1 }] }],
        ]);
        expect(importer.unlinked.value.map(({ id }) => id)).toEqual(['a']);
    });
});
