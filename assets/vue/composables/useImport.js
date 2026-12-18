import { computed, ref } from 'vue';
import { useApi } from './useApi.ts';
import { useToast } from './useToast.js';
import { formatDate } from './useDate.js';
import { t } from '../i18n/index.js';

export function useImport(service) {
    return createImporter(service, useApi(), useToast());
}

export function createImporter(service, api, toast, { importing = ref(false), problem = ref(null), items = ref([]) } = {}) {

    const unlinked = computed(() => items.value.filter((item) => item.components.length === 0));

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

    async function post() {
        try {
            return await api.post(`/api/services/${service.key}/import`);
        } catch (error) {
            if (error.link) toast.error(error.message, error.link);
            problem.value = { message: error.message, dates: [] };
            return null;
        }
    }

    async function announce(report) {
        toast.success(summary(report));
        problem.value = describeProblem(report);
        try {
            await loadItems();
        } catch {
            toast.warning(t('import.itemsNotRefreshed'));
        }
    }

    const link = (itemId, lines) => api.put(`/api/services/${service.key}/items/${itemId}`, { lines });

    return { service, importing, problem, items, unlinked, loadItems, run, link, dismiss: () => { problem.value = null; } };
}

function summary(report) {
    const parts = [
        t('import.summary.ordersImported', report.ordersImported),
        t('import.summary.ordersAlreadyImported', report.ordersAlreadyImported),
    ];
    if (report.productsCreated > 0) {
        parts.push(t('import.summary.productsCreated', report.productsCreated));
    }
    if (report.typesCreated > 0) {
        parts.push(t('import.summary.typesCreated', report.typesCreated));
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
    return t('import.summary.done', { service: report.label, parts: parts.join(', ') });
}

function describeProblem(report) {
    const parts = [];
    if (report.ordersWithoutEvent > 0) {
        parts.push(t('import.problem.ordersWithoutEvent', report.ordersWithoutEvent));
    }
    if (report.salesWithoutItems > 0) {
        parts.push(t('import.problem.salesWithoutItems', report.salesWithoutItems));
    }
    if (parts.length === 0) {
        return null;
    }
    return { message: parts.join(' '), dates: report.datesWithoutEvent.map(formatDate) };
}
