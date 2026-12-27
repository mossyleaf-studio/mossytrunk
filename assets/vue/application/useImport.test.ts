import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import { createImporter } from './useImport.ts';
import { ApiError } from '../infrastructure/http.ts';

const api = vi.hoisted(() => ({ post: vi.fn(), load: vi.fn(), put: vi.fn() }));
const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), warning: vi.fn() }));

vi.mock('../infrastructure/useApi.ts', () => ({ useApi: () => api }));
vi.mock('../i18n/useDate.ts', () => ({ formatDate: (value: string) => value }));
vi.mock('./useToast.ts', () => ({ useToast: () => toast }));
vi.mock('../i18n/index.ts', () => ({ t: (key: string, value: string | number | { parts: string }) => `${key}:${typeof value === 'object' ? value.parts : value}` }));

beforeEach(() => vi.resetAllMocks());

describe('createImporter', () => {
    it('mentions the sales skipped for incomplete data in the summary', async () => {
        const report = { label: 'SumUp', ordersImported: 2, ordersAlreadyImported: 0, productsCreated: 0, categoriesCreated: 0, feesUpdated: 0, ordersCancelled: 0, ordersWaitingForItems: 0, salesUnreadable: 2, ordersWithoutEvent: 0, salesWithoutItems: 0, datesWithoutEvent: [], refused: [] };
        api.post.mockResolvedValue(report);

        await createImporter({ key: 'sumup' }).run();

        expect(toast.success.mock.calls[0]?.[0]).toContain('import.summary.salesUnreadable:2');
    });

    it('mentions the links dropped in the summary', async () => {
        const report = { label: 'SumUp', ordersImported: 1, ordersAlreadyImported: 0, productsCreated: 0, categoriesCreated: 0, feesUpdated: 0, ordersCancelled: 0, ordersWaitingForItems: 0, salesUnreadable: 0, linksDropped: 1, ordersWithoutEvent: 0, salesWithoutItems: 0, datesWithoutEvent: [], refused: [] };
        api.post.mockResolvedValue(report);

        await createImporter({ key: 'sumup' }).run();

        expect(toast.success.mock.calls[0]?.[0]).toContain('import.summary.linksDropped:1');
    });

    it('keeps the import report and warns when only the reload of the items fails', async () => {
        const report = { label: 'SumUp', ordersImported: 1, ordersAlreadyImported: 0, productsCreated: 0, categoriesCreated: 0, feesUpdated: 0, ordersCancelled: 0, ordersWaitingForItems: 0, salesUnreadable: 0, ordersWithoutEvent: 0, salesWithoutItems: 0, datesWithoutEvent: [], refused: [] };
        api.post.mockResolvedValue(report);
        api.load.mockRejectedValue(new Error('Offline'));
        const importer = createImporter({ key: 'sumup' });

        expect(await importer.run()).toBe(report);

        expect(importer.problem.value).toBeNull();
        expect(toast.warning).toHaveBeenCalledWith('import.itemsNotRefreshed:undefined');
        expect(importer.importing.value).toBe(false);
    });

    it('lists the refused sales, even when nothing else is wrong', async () => {
        const report = { label: 'SumUp', ordersImported: 1, ordersAlreadyImported: 0, productsCreated: 0, categoriesCreated: 0, feesUpdated: 0, ordersCancelled: 0, ordersWaitingForItems: 0, salesUnreadable: 0, ordersWithoutEvent: 0, salesWithoutItems: 0, datesWithoutEvent: [], refused: [{ reference: 'BAD', placedAt: '2030-03-14T10:00:00+00:00', reason: 'No' }] };
        api.post.mockResolvedValue(report);
        const importer = createImporter({ key: 'sumup' });

        await importer.run();

        expect(toast.success.mock.calls[0]?.[0]).toContain('import.summary.salesRefused:1');
        expect(importer.problem.value?.message).toBe('import.problem.salesRefused:1');
        expect(importer.problem.value?.refused).toMatchObject([{ reference: 'BAD', reason: 'No' }]);
    });

    it('reports the failure of the import itself', async () => {
        api.post.mockRejectedValue(new Error('Refused'));
        const importer = createImporter({ key: 'sumup' });

        expect(await importer.run()).toBeNull();

        expect(importer.problem.value).toEqual({ message: 'Refused', dates: [], refused: [] });
        expect(api.load).not.toHaveBeenCalled();
    });

    it('toasts the sign-in link when the import fails on an expired session', async () => {
        const importer = createImporter({ key: 'sumup' });
        api.post.mockRejectedValue(new ApiError('', 401, [], 'sessionExpired'));

        await importer.run();

        expect(toast.error).toHaveBeenCalledWith('common.sessionExpired:undefined', { href: '/login', label: 'common.signIn:undefined' });
        expect(importer.problem.value).toEqual({ message: 'common.sessionExpired:undefined', dates: [], refused: [] });
    });

    it('ignores a run started while another is pending', async () => {
        let finish: (report: unknown) => void = () => {};
        api.post.mockImplementation(() => new Promise((resolve) => { finish = resolve; }));
        const importer = createImporter({ key: 'sumup' });

        const first = importer.run();
        expect(await importer.run()).toBeNull();
        finish({ label: 'SumUp', ordersImported: 0, ordersAlreadyImported: 0, ordersWithoutEvent: 0, salesWithoutItems: 0, datesWithoutEvent: [], refused: [] });
        await first;

        expect(api.post).toHaveBeenCalledOnce();
    });

    it('marks an item outside the catalogue instead of linking products and settles it', () => {
        const item = { id: 'a', externalRef: 'a', label: 'Mug', variation: null, components: [], outsideCatalogue: false, seenAt: '' };
        const importer = createImporter({ key: 'etsy' }, { items: ref([item, { ...item, id: 'b', outsideCatalogue: true }]) });

        void importer.link('a', [], true);
        void importer.link('b', [{ productId: 'p', variant: null, quantity: 1 }]);

        expect(api.put.mock.calls).toEqual([
            ['/api/services/etsy/items/a/outside-catalogue', undefined],
            ['/api/services/etsy/items/b', { lines: [{ productId: 'p', variant: null, quantity: 1 }] }],
        ]);
        expect(importer.unlinked.value.map(({ id }) => id)).toEqual(['a']);
    });
});
