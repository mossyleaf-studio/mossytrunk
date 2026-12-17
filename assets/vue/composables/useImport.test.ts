import { describe, expect, it, vi } from 'vitest';
import { createImporter } from './useImport.js';

vi.mock('./useApi.ts', () => ({ useApi: vi.fn() }));
vi.mock('./useToast.js', () => ({ useToast: vi.fn() }));
vi.mock('../i18n/index.js', () => ({ t: (key: string, value: unknown) => `${key}:${typeof value === 'object' ? (value as { parts: string }).parts : value}` }));

describe('createImporter', () => {
    it('mentions the sales skipped for incomplete data in the summary', async () => {
        const report = { label: 'SumUp', ordersImported: 2, ordersAlreadyImported: 0, productsCreated: 0, typesCreated: 0, feesUpdated: 0, ordersCancelled: 0, ordersWaitingForItems: 0, salesUnreadable: 2, ordersWithoutEvent: 0, salesWithoutItems: 0, datesWithoutEvent: [] };
        const toast = { success: vi.fn() };
        const api = { post: vi.fn().mockResolvedValue(report), load: vi.fn() };

        await createImporter({ key: 'sumup' }, api, toast).run();

        expect(toast.success.mock.calls[0][0]).toContain('import.summary.salesUnreadable:2');
    });
});
