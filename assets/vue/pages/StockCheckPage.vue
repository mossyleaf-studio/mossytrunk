<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseSwitch from '../components/ui/BaseSwitch.vue';
import StockCountTable from '../components/stock/StockCountTable.vue';
import type { StockCheck, StockSheetLine } from '../types/stock.ts';
import { normalize } from '../composables/useSearch.ts';
import { firstError } from '../composables/loadErrors.ts';
import { useEvent } from '../composables/useEvents.ts';
import { useStock } from '../composables/useStock.ts';
import { useFormSubmit } from '../composables/useFormSubmit.ts';
import { useToast } from '../composables/useToast.ts';
import FormError from '../components/ui/FormError.vue';
import { useStockCountDraft } from '../composables/useStockCountDraft.ts';
import { leaveAfterSave } from '../composables/useNavigation.ts';
import BackLink from '../components/ui/BackLink.vue';

const props = defineProps<{ eventId: string }>();

const { event, loadError: eventError, load } = useEvent(props.eventId);
const { stockSheet, stockChecks, takeStockCheck } = useStock();
const { run, saving, errors } = useFormSubmit();
const toast = useToast();
const { t } = useI18n();

const sheet = ref<StockSheetLine[]>([]);
const checks = ref<StockCheck[]>([]);
const sheetError = ref<Error | null>(null);
const failure = firstError(sheetError, eventError);
const counts = reactive<Record<string, number | null>>({});
const search = ref('');
const soldOnly = ref(true);
const saved = ref(false);
const lineErrors = ref<Record<string, string | undefined>>({});

const draft = useStockCountDraft(props.eventId, counts);
const keyOf = (line: StockSheetLine) => `${line.productId}|${line.variant ?? ''}`;
const updateCount = (key: string, value: number | null) => { counts[key] = value; };
const counted = computed(() => sheet.value.filter((line) => counts[keyOf(line)] !== null && counts[keyOf(line)] !== undefined));
const visible = computed(() => {
    const needle = normalize(search.value.trim());
    return sheet.value.filter((line) => (!soldOnly.value || line.supply || line.soldAtEvent > 0 || counts[keyOf(line)] != null)
        && (needle === '' || normalize(line.label).includes(needle)));
});

async function onSubmit() {
    const sent = counted.value;
    const payload = sent.map((line) => ({ productId: line.productId, variant: line.variant, counted: counts[keyOf(line)] }));
    const accepted = await run(() => takeStockCheck(props.eventId, payload));
    lineErrors.value = Object.fromEntries(sent.map((line, index) => [keyOf(line), errors.value[`items[${index}].counted`]]));
    if (!accepted) return;
    toast.success(t('stock.check.saved', payload.length));
    saved.value = true;
    draft.forget();
    leaveAfterSave(`/events/${props.eventId}`);
}

const reload = () => Promise.all([stockSheet(props.eventId, sheet, sheetError), stockChecks(props.eventId, checks, ref<Error | null>(null)), load()]);
const lastCheckedAt = () => checks.value.map((check) => check.checkedAt).sort().at(-1) ?? null;

onMounted(async () => {
    await reload();
    draft.restore(lastCheckedAt());
    soldOnly.value = sheet.value.some((line) => line.soldAtEvent > 0);
});
</script>

<template>
    <AppLayout :title="t('stock.check.title')" :failure="failure" @retry="reload">
        <template #back><BackLink :href="`/events/${eventId}`">{{ event?.name ?? t('stock.check.eventFallback') }}</BackLink></template>
        <template #actions>
            <BaseButton :loading="saving" :disabled="saved || counted.length === 0" @click="onSubmit">{{ t('stock.check.save') }}</BaseButton>
        </template>

        <BaseCard v-if="!sheetError">
            <FormError v-if="errors.form">{{ errors.form }}</FormError>
            <FormError v-else-if="Object.keys(errors).length">{{ t('ui.form.errorSummary', { count: Object.keys(errors).length }, Object.keys(errors).length) }}</FormError>
            <p class="stock-check-page__intro">
                {{ t('stock.check.intro') }}
            </p>
            <div class="stock-check-page__filters">
                <input v-model="search" class="control control--compact stock-check-page__search" type="search" :placeholder="t('stock.check.searchPlaceholder')" :aria-label="t('stock.check.searchLabel')">
                <label class="stock-check-page__sold-only"><BaseSwitch v-model="soldOnly" /> {{ t('stock.check.soldOnly') }}</label>
                <span class="stock-check-page__count">{{ t('stock.check.counted', counted.length) }}</span>
            </div>
            <StockCountTable :lines="visible" :counts="counts" :key-of="keyOf" :errors="lineErrors" @update-count="updateCount" />
        </BaseCard>
    </AppLayout>
</template>

<style scoped>
.stock-check-page__intro { margin: 0 0 var(--space-3); color: var(--color-muted); }
.stock-check-page__filters { display: flex; align-items: center; gap: var(--space-4); flex-wrap: wrap; margin-bottom: var(--space-3); }
.stock-check-page__search { min-width: 13.75rem; }
.stock-check-page__sold-only { display: inline-flex; align-items: center; gap: var(--space-2); font-size: var(--font-size-md); }
.stock-check-page__count { margin-left: auto; color: var(--color-muted); font-size: var(--font-size-md); }
</style>
