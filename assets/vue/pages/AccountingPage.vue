<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { I18nT, useI18n } from 'vue-i18n';
import { ToggleGroupItem } from 'reka-ui';
import AppLayout from '../layouts/AppLayout.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseSelect from '../components/ui/BaseSelect.vue';
import ChoiceGroup from '../components/ui/ChoiceGroup.vue';
import MoneyAmount from '../components/ui/MoneyAmount.vue';
import DeclarationSlip from '../components/accounting/DeclarationSlip.vue';
import OrdersExport from '../components/accounting/OrdersExport.vue';
import PeriodLedger from '../components/accounting/PeriodLedger.vue';
import StockPotential from '../components/stock/StockPotential.vue';
import type { DeclarationPeriod } from '../types/accounting.ts';
import { periodLabel, periodOf, useAccounting } from '../composables/useAccounting.ts';
import { useMutation } from '../composables/useMutation.ts';

const { t } = useI18n();
const { overview, potential, loadError, load, loadPotential, setPeriodicity, declare, withdraw, exportUrl } = useAccounting();
const { run, busy: saving } = useMutation({ reload: () => reload() });

const selectedKey = ref<string | null>(null);

const yearOptions = computed(() => (overview.value?.years ?? []).map((year) => ({ value: String(year), label: String(year) })));
const allPeriods = computed(() => [...(overview.value?.pending ?? []), ...(overview.value?.periods ?? [])]);
const defaultPeriod = computed(() => overview.value?.pending[0] ?? overview.value?.periods.find((period) => period.status === 'current') ?? overview.value?.periods[0] ?? null);
const selected = computed(() => allPeriods.value.find((period) => period.key === selectedKey.value) ?? defaultPeriod.value);
const otherYearsPending = computed(() => (overview.value?.pending ?? []).filter((period) => !overview.value?.periods.some((shown) => shown.key === period.key)));

async function reload(year = overview.value?.year) {
    await load(year);
}

async function onYear(year: string | number) {
    selectedKey.value = null;
    await reload(Number(year));
}

async function onPeriodicity(periodicity: string | number) {
    if ((periodicity !== 'monthly' && periodicity !== 'quarterly') || periodicity === overview.value?.periodicity) return;
    if (await run(() => setPeriodicity(periodicity), periodicity === 'monthly' ? t('accounting.toast.monthly') : t('accounting.toast.quarterly'))) selectedKey.value = null;
}

async function onDeclare(period: DeclarationPeriod) {
    if (await run(() => declare(period.key), t('accounting.toast.declared', { period: periodOf(period) }))) selectedKey.value = null;
}

async function onWithdraw(period: DeclarationPeriod) {
    await run(() => withdraw(period.key), t('accounting.toast.withdrawn', { period: periodOf(period) }));
}

const loadAll = () => Promise.all([load(), loadPotential()]);

onMounted(loadAll);
</script>

<template>
    <AppLayout :title="t('accounting.title')" :failure="loadError" @retry="loadAll">
        <template #actions>
            <template v-if="overview">
                <ChoiceGroup :model-value="overview.periodicity" class="accounting-page__periodicity" :aria-label="t('accounting.periodicity.label')" @update:model-value="onPeriodicity">
                    <ToggleGroupItem value="monthly" class="accounting-page__periodicity-item">{{ t('accounting.periodicity.monthly') }}</ToggleGroupItem>
                    <ToggleGroupItem value="quarterly" class="accounting-page__periodicity-item">{{ t('accounting.periodicity.quarterly') }}</ToggleGroupItem>
                </ChoiceGroup>
                <BaseSelect :model-value="String(overview.year)" :options="yearOptions" :aria-label="t('accounting.year')" size="small" @update:model-value="onYear" />
            </template>
        </template>

        <div v-if="overview" class="accounting-page">
            <section class="accounting-page__urssaf" aria-labelledby="urssaf-title">
                <header class="accounting-page__intro">
                    <h2 id="urssaf-title" class="accounting-page__heading">{{ t('accounting.urssaf') }}</h2>
                    <p class="accounting-page__subtitle">
                        {{ t('accounting.subtitle', overview.pending.length) }}
                        <template v-if="otherYearsPending.length">
                            {{ t('accounting.otherYears') }}
                            <template v-for="(period, index) in otherYearsPending" :key="period.key">
                                <span v-if="index">, </span>
                                <button
                                    type="button"
                                    :class="['accounting-page__pending-link', { 'accounting-page__pending-link--late': period.status === 'late', 'accounting-page__pending-link--selected': period.key === selected?.key }]"
                                    :aria-pressed="period.key === selected?.key"
                                    @click="selectedKey = period.key"
                                >{{ periodLabel(period) }}</button>
                            </template>
                        </template>
                        ·
                        <I18nT keypath="accounting.yearTotal">
                            <template #year>{{ overview.year }}</template>
                            <template #turnover><MoneyAmount :cents="overview.yearTurnover" /></template>
                            <template #contribution><MoneyAmount :cents="overview.yearContribution" /></template>
                        </I18nT>
                    </p>
                </header>
                <BaseCard>
                    <div class="accounting-page__declaration">
                        <PeriodLedger :periods="overview.periods" :selected-key="selected?.key" @select="selectedKey = $event.key" />
                        <DeclarationSlip v-if="selected" :period="selected" :rate="overview.rate" :saving="saving" @declare="onDeclare" @withdraw="onWithdraw" />
                    </div>
                </BaseCard>
            </section>

            <div class="accounting-page__tools">
                <BaseCard v-if="potential" :title="t('stock.potential.title')">
                    <StockPotential :potential="potential" />
                </BaseCard>
                <BaseCard :title="t('accounting.export.title')">
                    <OrdersExport :url-for="exportUrl" />
                </BaseCard>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.accounting-page { display: flex; flex-direction: column; gap: var(--space-6); }
.accounting-page__urssaf { display: flex; flex-direction: column; gap: var(--space-4); }
.accounting-page__intro { display: flex; flex-direction: column; gap: var(--space-1); }
.accounting-page__heading { margin: 0; font-size: 1.35rem; }
.accounting-page__subtitle { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.accounting-page__pending-link { padding: 0; border: none; background: none; color: var(--color-accent-strong); font: inherit; cursor: pointer; }
.accounting-page__pending-link:hover, .accounting-page__pending-link--selected { text-decoration: underline; text-underline-offset: 0.1875rem; }
.accounting-page__pending-link--selected { font-weight: 600; }
.accounting-page__pending-link--late { color: var(--color-danger); }
.accounting-page__declaration { display: flex; flex-direction: column; gap: var(--space-5); }
.accounting-page__tools { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: var(--space-6); align-items: start; }

.accounting-page__periodicity { display: inline-flex; padding: 0.125rem; border: 0.0625rem solid var(--color-border-strong); border-radius: var(--radius); background: var(--color-surface); }

.accounting-page__periodicity-item {
    padding: var(--space-1) var(--space-3);
    border: none;
    border-radius: var(--radius-inner);
    background: none;
    color: var(--color-muted);
    font: inherit;
    font-size: var(--font-size-md);
    cursor: pointer;
    transition: background var(--transition), color var(--transition);
}

.accounting-page__periodicity-item:focus-visible { outline-offset: 0.0625rem; }
.accounting-page__periodicity-item[data-state="on"] { background: var(--color-ink); color: var(--color-surface); }
</style>
