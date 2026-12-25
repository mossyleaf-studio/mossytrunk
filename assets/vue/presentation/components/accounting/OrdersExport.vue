<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Download } from '@lucide/vue';
import { ToggleGroupItem } from 'reka-ui';
import BaseButton from '../ui/BaseButton.vue';
import BaseDateRangePicker from '../ui/BaseDateRangePicker.vue';
import ChoiceGroup from '../ui/ChoiceGroup.vue';
import { exportPeriods } from '../../../domain/exportPeriods.ts';
import { localDay } from '../../../domain/days.ts';
import { formatDate } from '../../../i18n/useDate.ts';

const props = defineProps<{
    urlFor: (from: string, to: string) => string;
}>();

const { t } = useI18n();

const periods = exportPeriods(localDay());
const presets = {
    lastMonth: { label: 'accounting.export.lastMonth', ...periods.lastMonth },
    lastQuarter: { label: 'accounting.export.lastQuarter', ...periods.lastQuarter },
    thisYear: { label: 'accounting.export.thisYear', ...periods.thisYear },
    custom: { label: 'accounting.export.custom' },
};
type Preset = keyof typeof presets;

const choice = ref<Preset>('lastMonth');
const customFrom = ref('');
const customTo = ref('');

const range = computed(() => (choice.value === 'custom' ? { from: customFrom.value, to: customTo.value } : presets[choice.value]));
const ready = computed(() => Boolean(range.value.from && range.value.to));
</script>

<template>
    <div class="orders-export">
        <ChoiceGroup v-model="choice" class="orders-export__presets" :aria-label="t('accounting.export.label')">
            <ToggleGroupItem v-for="(preset, key) in presets" :key="key" :value="key" class="chip">{{ t(preset.label) }}</ToggleGroupItem>
        </ChoiceGroup>
        <div v-if="choice === 'custom'" class="orders-export__custom">
            <BaseDateRangePicker v-model:start="customFrom" v-model:end="customTo" :aria-label="t('accounting.export.custom')" />
        </div>
        <div class="orders-export__footer">
            <p class="orders-export__summary">
                <template v-if="ready">{{ t('accounting.export.summary', { from: formatDate(range.from), to: formatDate(range.to) }) }}</template>
                <template v-else>{{ t('accounting.export.chooseDates') }}</template>
            </p>
            <BaseButton v-if="ready" :href="props.urlFor(range.from, range.to)" variant="secondary" download data-turbo="false">
                <Download size="1rem" aria-hidden="true" /> {{ t('accounting.export.download') }}
            </BaseButton>
        </div>
    </div>
</template>

<style scoped>
.orders-export { display: flex; flex-direction: column; gap: var(--space-4); }
.orders-export__presets { display: flex; gap: var(--space-2); flex-wrap: wrap; }

.orders-export__custom { max-width: 24rem; }
.orders-export__footer { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); flex-wrap: wrap; }
.orders-export__summary { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
</style>
