<script setup lang="ts">
import { onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseSwitch from '../components/ui/BaseSwitch.vue';
import StockCountTable from '../components/stock/StockCountTable.vue';
import BackLink from '../components/ui/BackLink.vue';
import { countKey } from '../../domain/stock.ts';
import { firstError } from '../../application/loadErrors.ts';
import { useEvent } from '../../application/useEvent.ts';
import { useStockCount } from '../../application/useStockCount.ts';
import { useStockSheetFilters } from '../composables/useStockSheetFilters.ts';

const props = defineProps<{ eventId: string }>();

const { event, loadError: eventError, load: loadEvent } = useEvent(props.eventId);
const { sheet, counts, counted, lineErrors, saved, busy, loadError: sheetError, load, updateCount, save } = useStockCount(props.eventId);
const { search, soldOnly, visible } = useStockSheetFilters(sheet, counts);
const failure = firstError(sheetError, eventError);
const { t } = useI18n();

const reload = () => Promise.all([load(), loadEvent()]);

onMounted(reload);
</script>

<template>
    <AppLayout :title="t('stock.check.title')" :failure="failure" @retry="reload">
        <template #back><BackLink :href="`/events/${eventId}`">{{ event?.name ?? t('stock.check.eventFallback') }}</BackLink></template>
        <template #actions>
            <BaseButton :loading="busy" :disabled="saved || counted.length === 0" @click="save">{{ t('stock.check.save') }}</BaseButton>
        </template>

        <BaseCard v-if="!sheetError">
            <p class="stock-check-page__intro">
                {{ t('stock.check.intro') }}
            </p>
            <div class="stock-check-page__filters">
                <input v-model="search" class="control control--compact stock-check-page__search" type="search" :placeholder="t('stock.check.searchPlaceholder')" :aria-label="t('stock.check.searchLabel')">
                <label class="stock-check-page__sold-only"><BaseSwitch v-model="soldOnly" /> {{ t('stock.check.soldOnly') }}</label>
                <span class="stock-check-page__count">{{ t('stock.check.counted', counted.length) }}</span>
            </div>
            <StockCountTable :lines="visible" :counts="counts" :key-of="countKey" :errors="lineErrors" @update-count="updateCount" />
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
