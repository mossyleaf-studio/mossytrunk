import { describe, expect, it, vi } from 'vitest';
import type { ImportReport } from '../domain/serviceImport.ts';
import { importProblem, importSummary } from './importMessages.ts';

vi.mock('../i18n/useDate.ts', () => ({ formatDate: (value: string) => `on ${value}` }));
vi.mock('../i18n/index.ts', () => ({ t: (key: string, value: string | number | { parts: string }) => `${key}:${typeof value === 'object' ? value.parts : value}` }));

const report: ImportReport = {
    service: 'sumup', label: 'SumUp', ordersImported: 0, ordersAlreadyImported: 0, productsCreated: 0, categoriesCreated: 0,
    ordersWithoutEvent: 0, datesWithoutEvent: [], ordersWaitingForItems: 0, itemsToLink: 0, salesWithoutItems: 0, linksDropped: 0,
    feesUpdated: 0, ordersCancelled: 0, salesUnreadable: 0, unreadableReferences: [], leftOut: [], refused: [],
};

describe('import messages', () => {
    it('only counts the imported and already imported orders when there is nothing to add', () => {
        expect(importSummary(report)).toBe('import.summary.done:import.summary.ordersImported:0, import.summary.ordersAlreadyImported:0');
        expect(importProblem(report)).toBeNull();
    });

    it('says how many orders have no event, with their dates', () => {
        expect(importProblem({ ...report, ordersWithoutEvent: 2, datesWithoutEvent: ['2030-03-14'] }))
            .toEqual({ message: 'import.problem.ordersWithoutEvent:2', dates: ['on 2030-03-14'], refused: [] });
    });

    it('says how many sales have no items', () => {
        expect(importProblem({ ...report, salesWithoutItems: 3 })?.message).toBe('import.problem.salesWithoutItems:3');
    });

    it('lists each refused sale with its reference, date and reason', () => {
        expect(importProblem({ ...report, refused: [{ reference: 'BAD', placedAt: '2030-03-14', reason: 'No' }] }))
            .toEqual({ message: 'import.problem.salesRefused:1', dates: [], refused: [{ reference: 'BAD', date: 'on 2030-03-14', reason: 'No' }] });
    });
});
