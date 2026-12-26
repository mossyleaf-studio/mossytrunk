import type { ImportReport } from '../domain/serviceImport.ts';
import { formatDate } from '../i18n/useDate.ts';
import { t } from '../i18n/index.ts';

export interface ImportProblem {
    message: string;
    dates: string[];
    refused: { reference: string; date: string; reason: string }[];
}

export function importSummary(report: ImportReport): string {
    const parts = [
        t('import.summary.ordersImported', report.ordersImported),
        t('import.summary.ordersAlreadyImported', report.ordersAlreadyImported),
    ];
    if (report.productsCreated > 0) {
        parts.push(t('import.summary.productsCreated', report.productsCreated));
    }
    if (report.categoriesCreated > 0) {
        parts.push(t('import.summary.categoriesCreated', report.categoriesCreated));
    }
    if (report.feesUpdated > 0) {
        parts.push(t('import.summary.feesUpdated', report.feesUpdated));
    }
    if (report.ordersCancelled > 0) {
        parts.push(t('import.summary.ordersCancelled', report.ordersCancelled));
    }
    if (report.ordersWaitingForItems > 0) {
        parts.push(t('import.summary.ordersWaitingForItems', report.ordersWaitingForItems));
    }
    if (report.linksDropped > 0) {
        parts.push(t('import.summary.linksDropped', report.linksDropped));
    }
    if (report.salesUnreadable > 0) {
        parts.push(t('import.summary.salesUnreadable', report.salesUnreadable));
    }
    if (report.refused.length > 0) {
        parts.push(t('import.summary.salesRefused', report.refused.length));
    }
    return t('import.summary.done', { service: report.label, parts: parts.join(', ') });
}

export function importProblem(report: ImportReport): ImportProblem | null {
    const parts: string[] = [];
    if (report.ordersWithoutEvent > 0) {
        parts.push(t('import.problem.ordersWithoutEvent', report.ordersWithoutEvent));
    }
    if (report.salesWithoutItems > 0) {
        parts.push(t('import.problem.salesWithoutItems', report.salesWithoutItems));
    }
    if (report.refused.length > 0) {
        parts.push(t('import.problem.salesRefused', report.refused.length));
    }
    if (parts.length === 0) {
        return null;
    }
    return {
        message: parts.join(' '),
        dates: report.datesWithoutEvent.map(formatDate),
        refused: report.refused.map(({ reference, placedAt, reason }) => ({ reference, date: formatDate(placedAt), reason })),
    };
}
