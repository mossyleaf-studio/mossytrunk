<script setup lang="ts">
import { sumCents } from '../../domain/cents.ts';
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import BaseSelect from '../components/ui/BaseSelect.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import BestSellers from '../components/dashboard/BestSellers.vue';
import MonthlyResultChart from '../components/dashboard/MonthlyResultChart.vue';
import ResultsTable from '../components/dashboard/ResultsTable.vue';
import TodoCard from '../components/dashboard/TodoCard.vue';
import ResultBars from '../components/reporting/ResultBars.vue';
import ResultReceipt from '../components/reporting/ResultReceipt.vue';
import { useDashboard } from '../../application/useDashboard.ts';
import { monthName } from '../composables/dashboardWording.ts';
import { resultGroups } from '../composables/useResultLines.ts';
import { useCategoryColors } from '../composables/useCategoryColor.ts';
import { formatDate } from '../../i18n/useDate.ts';
import { formatContributionRate } from '../../i18n/useMoney.ts';
import { firstError } from '../../application/loadErrors.ts';
import { usePlanning } from '../../application/usePlanning.ts';

const { t } = useI18n();
const { dashboard, loadError, load } = useDashboard();
const monthLabel = (row: { month: number }) => monthName(row.month);
const yearLabel = (row: { year: number }) => String(row.year);
const { colors: categoryColors, load: loadCategories } = useCategoryColors();
const { planning, loadError: planningError, load: loadPlanning } = usePlanning();
const failure = firstError(loadError, planningError);
const isEmpty = computed(() => dashboard.value !== null && dashboard.value.byYear.length === 0 && dashboard.value.events.length === 0);
const yearOptions = computed(() => (dashboard.value?.years ?? []).map((year) => ({ value: year, label: String(year) })));

const receiptGroups = computed(() => (dashboard.value ? resultGroups(dashboard.value.total, {
    label: (key) => t(`dashboard.receipt.${key}`),
    urssafHint: formatContributionRate(dashboard.value.rates.sales / 100),
    artistAuthorHint: formatContributionRate(dashboard.value.rates.commissions / 100),
}) : []));

const eventBars = computed(() => (dashboard.value?.events ?? []).map((event) => ({
    id: event.id,
    label: event.name,
    meta: formatDate(event.startDate),
    value: event.result,
    turnover: event.turnover,
    href: `/events/${event.id}`,
})));

const reload = () => Promise.all([load(), loadCategories(), loadPlanning()]);

onMounted(reload);
</script>

<template>
    <AppLayout :title="t('dashboard.title')" :failure="failure" @retry="reload">
        <template #actions>
            <BaseSelect v-if="dashboard && !isEmpty" :model-value="dashboard.year" :options="yearOptions" size="small" :aria-label="t('dashboard.year')" @update:model-value="(year) => load(year)" />
        </template>

        <TodoCard :planning="planning" :dashboard="isEmpty ? null : dashboard" />

        <section v-if="isEmpty" class="dashboard-page__welcome" aria-labelledby="dashboard-welcome">
            <h2 id="dashboard-welcome" class="dashboard-page__welcome-title">{{ t('dashboard.welcome.title') }}</h2>
            <p class="dashboard-page__welcome-text">
                {{ t('dashboard.welcome.text') }}
            </p>
            <div class="dashboard-page__welcome-actions">
                <BaseButton href="/events?new">{{ t('dashboard.welcome.createEvent') }}</BaseButton>
            </div>
        </section>

        <div v-else-if="dashboard" class="dashboard-page">
            <ResultReceipt :title="t('dashboard.receipt.title', { year: dashboard.year })" :turnover="sumCents([dashboard.total.turnover, dashboard.total.commissions])" :groups="receiptGroups" :result="dashboard.total.result" result-test="year-result">
                <template #summary>
                    <p class="dashboard-page__summary">
                        {{ t('dashboard.summary', { orders: t('dashboard.orderCount', dashboard.total.orderCount), events: t('dashboard.eventCount', dashboard.events.length) }) }}
                    </p>
                    <p v-if="dashboard.total.commissionCount > 0" class="dashboard-page__summary">{{ t('dashboard.commissionCount', dashboard.total.commissionCount) }}</p>
                </template>
            </ResultReceipt>

            <BaseCard :title="t('dashboard.byMonth')">
                <MonthlyResultChart :months="dashboard.months" />
            </BaseCard>

            <div class="dashboard-page__pair">
                <BaseCard :title="t('dashboard.events.title')">
                    <ResultBars v-if="eventBars.length" :items="eventBars" :label="t('dashboard.events.label')" />
                    <EmptyState v-else>{{ t('dashboard.events.empty', { year: dashboard.year }) }}</EmptyState>
                </BaseCard>
                <BaseCard :title="t('dashboard.bestSellers.title')">
                    <BestSellers v-if="dashboard.products.length" :products="dashboard.products" :categories="dashboard.categories" :category-colors="categoryColors" />
                    <EmptyState v-else>{{ t('dashboard.bestSellers.empty', { year: dashboard.year }) }}</EmptyState>
                </BaseCard>
            </div>

            <BaseCard :title="t('dashboard.monthlyDetail')">
                <ResultsTable
                    :rows="dashboard.months"
                    :label-header="t('dashboard.month')"
                    :label="monthLabel"
                    :total="dashboard.total"
                    collapsible
                />
                <p class="dashboard-page__note">{{ t('dashboard.expensesNote') }} {{ t('dashboard.commissionsNote') }}</p>
            </BaseCard>

            <BaseCard v-if="dashboard.byYear.length > 1" :title="t('dashboard.yearComparison')">
                <ResultsTable :rows="dashboard.byYear" :label-header="t('dashboard.year')" :label="yearLabel" />
            </BaseCard>
        </div>
    </AppLayout>
</template>

<style scoped>
.dashboard-page { display: flex; flex-direction: column; gap: var(--space-5); }
.dashboard-page__pair { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(22rem, 100%), 1fr)); gap: var(--space-5); align-items: start; }
.dashboard-page__summary { color: var(--color-muted); }
.dashboard-page__welcome {
    max-width: 36rem;
    padding: var(--space-6);
    background: var(--color-surface);
    border: 0.0625rem solid var(--color-border);
    border-radius: var(--radius);
}

.dashboard-page__welcome-title { margin: 0 0 var(--space-2); }
.dashboard-page__welcome-text { margin: 0 0 var(--space-5); color: var(--color-muted); }
.dashboard-page__welcome-actions { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.dashboard-page__note { margin: var(--space-3) 0 0; color: var(--color-muted); font-size: var(--font-size-md); }
</style>
