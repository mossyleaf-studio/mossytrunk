import { computed, reactive, ref } from 'vue';
import { countedLines, countedPayload, countKey, lastCheckedAt, lineRefusals, type StockCounts, type StockSheetLine } from '../domain/stock.ts';
import { t } from '../i18n/index.ts';
import { loadStockSheet, takeStockCheck } from '../infrastructure/api/stock.ts';
import { ApiError } from '../infrastructure/http.ts';
import { hasFieldErrors } from '../infrastructure/payloadGuards.ts';
import { useMutation } from './useMutation.ts';
import { leaveAfterSave } from './useNavigation.ts';
import { useStockChecks } from './useStockChecks.ts';
import { useStockCountDraft } from './useStockCountDraft.ts';

export function useStockCount(eventId: string) {
    const sheet = ref<StockSheetLine[]>([]);
    const loadError = ref<Error | null>(null);
    const counts = reactive<StockCounts>({});
    const lineErrors = ref<Record<string, string | undefined>>({});
    const saved = ref(false);
    const { run, busy } = useMutation();
    const history = useStockChecks(eventId);
    const draft = useStockCountDraft(eventId, counts);
    const counted = computed(() => countedLines(sheet.value, counts));
    const updateCount = (key: string, value: number | null | undefined) => {
        counts[key] = value;
    };

    async function load() {
        try {
            await history.load();
        } finally {
            draft.restore(lastCheckedAt(history.checks.value));
            await loadStockSheet(eventId, sheet, loadError);
        }
    }

    function refusal(sent: StockSheetLine[], error: ApiError): ApiError {
        lineErrors.value = lineRefusals(sent, error.fieldErrors);
        const refused = sent.find((line) => lineErrors.value[countKey(line)]);
        if (!refused) return error;
        return new ApiError(t('stock.check.refusedLine', { label: refused.label, message: lineErrors.value[countKey(refused)] }), error.status);
    }

    async function save() {
        const sent = counted.value;
        const payload = countedPayload(sent, counts);
        lineErrors.value = {};
        const take = () => takeStockCheck(eventId, payload).catch((error: unknown) => {
            throw hasFieldErrors(error) ? refusal(sent, error) : error;
        });
        if (!(await run(take, t('stock.check.saved', payload.length)))) return;
        saved.value = true;
        draft.forget();
        leaveAfterSave(`/events/${eventId}`);
    }

    return { sheet, counts, counted, lineErrors, saved, busy, loadError, load, updateCount, save };
}
