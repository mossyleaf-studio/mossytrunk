import { computed, ref, type Ref } from 'vue';
import type { ExternalItem, ImportReport } from '../domain/serviceImport.ts';
import type { ErrorLink } from '../infrastructure/http.ts';
import { useApi } from '../infrastructure/useApi.ts';
import { useToast } from '../application/useToast.ts';
import { formatDate } from '../i18n/useDate.ts';
import { t } from '../i18n/index.js';

interface ImportService {
    key: string;
}


interface Problem {
    message: string;
    dates: string[];
    refused: { reference: string; date: string; reason: string }[];
}

interface ImporterState {
    importing: Ref<boolean>;
    problem: Ref<Problem | null>;
    items: Ref<ExternalItem[]>;
}

interface Api {
    post: (url: string) => Promise<unknown>;
    put: (url: string, body: unknown) => Promise<unknown>;
    load: (url: string, target: Ref<ExternalItem[]>) => Promise<unknown>;
}

type Toast = Pick<ReturnType<typeof useToast>, 'success' | 'error' | 'warning'>;

export function useImport(service: ImportService) {
    return createImporter(service, useApi(), useToast());
}

export function createImporter<S extends ImportService>(service: S, api: Api, toast: Toast, { importing = ref(false), problem = ref<Problem | null>(null), items = ref<ExternalItem[]>([]) }: Partial<ImporterState> = {}) {
    const unlinked = computed(() => items.value.filter((item) => item.components.length === 0 && !item.outsideCatalogue));

    async function loadItems() {
        await api.load(`/api/services/${service.key}/items`, items);
    }

    async function run() {
        if (importing.value) return null;
        importing.value = true;
        problem.value = null;
        try {
            const report = await post();
            if (report) await announce(report);
            return report;
        } finally {
            importing.value = false;
        }
    }

    async function post(): Promise<ImportReport | null> {
        try {
            return (await api.post(`/api/services/${service.key}/import`)) as ImportReport;
        } catch (caught) {
            const error = caught as { message: string; link?: ErrorLink };
            if (error.link) toast.error(error.message, error.link);
            problem.value = { message: error.message, dates: [], refused: [] };
            return null;
        }
    }

    async function announce(report: ImportReport) {
        toast.success(summary(report));
        problem.value = describeProblem(report);
        try {
            await loadItems();
        } catch {
            toast.warning(t('import.itemsNotRefreshed'));
        }
    }

    const link = (itemId: string, lines: unknown, outsideCatalogue = false) => (outsideCatalogue
        ? api.put(`/api/services/${service.key}/items/${itemId}/outside-catalogue`, undefined)
        : api.put(`/api/services/${service.key}/items/${itemId}`, { lines }));

    return { service, importing, problem, items, unlinked, loadItems, run, link, dismiss: () => { problem.value = null; } };
}

function summary(report: ImportReport): string {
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

function describeProblem(report: ImportReport): Problem | null {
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
