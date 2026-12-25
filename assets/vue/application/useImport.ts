import { computed, ref, type Ref } from 'vue';
import { isToLink, type ExternalItem, type ImportReport, type LinkedLine } from '../domain/serviceImport.ts';
import type { ErrorLink } from '../infrastructure/http.ts';
import { importSales, linkServiceItem, loadServiceItems } from '../infrastructure/api/services.ts';
import { importProblem, importSummary, type ImportProblem } from './importMessages.ts';
import { useToast } from './useToast.ts';
import { t } from '../i18n/index.js';

interface ImportService {
    key: string;
}

interface ImporterState {
    importing: Ref<boolean>;
    problem: Ref<ImportProblem | null>;
    items: Ref<ExternalItem[]>;
}

export function createImporter<S extends ImportService>(service: S, { importing = ref(false), problem = ref<ImportProblem | null>(null), items = ref<ExternalItem[]>([]) }: Partial<ImporterState> = {}) {
    const toast = useToast();
    const unlinked = computed(() => items.value.filter(isToLink));

    async function loadItems() {
        await loadServiceItems(service.key, items);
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
            return (await importSales(service.key)) ?? null;
        } catch (caught) {
            const error = caught as { message: string; link?: ErrorLink };
            if (error.link) toast.error(error.message, error.link);
            problem.value = { message: error.message, dates: [], refused: [] };
            return null;
        }
    }

    async function announce(report: ImportReport) {
        toast.success(importSummary(report));
        problem.value = importProblem(report);
        try {
            await loadItems();
        } catch {
            toast.warning(t('import.itemsNotRefreshed'));
        }
    }

    const link = (itemId: string, lines: LinkedLine[], outsideCatalogue = false) => linkServiceItem(service.key, itemId, lines, outsideCatalogue);

    return { service, importing, problem, items, unlinked, loadItems, run, link, dismiss: () => { problem.value = null; } };
}
