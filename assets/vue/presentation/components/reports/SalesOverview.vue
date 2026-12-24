<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseCard from '../ui/BaseCard.vue';
import FormDisclosure from '../ui/FormDisclosure.vue';
import Notice from '../ui/Notice.vue';
import ChangeMark from './ChangeMark.vue';
import SalesByCategory from './SalesByCategory.vue';
import { useKeyFigures } from '../../../composables/useKeyFigures.ts';
import { formatCents } from '../../../composables/useMoney.ts';
import { formatDateSpan } from '../../../composables/useDate.ts';
import type { ProductsAnalysis, ProductsReport } from '../../../domain/productReport.ts';

const props = defineProps<{ report: ProductsReport; sleeping: ProductsAnalysis['totals']['sleepingStock'] }>();
const { t } = useI18n();
const figures = useKeyFigures(() => props.report, () => props.sleeping);
const compared = computed(() => (props.report.previous ? formatDateSpan(props.report.previous.from, props.report.previous.to) : null));
</script>

<template>
    <BaseCard :title="t('reports-overview.title')" class="sales-overview">
        <div class="sales-overview__body">
            <dl class="sales-overview__figures">
                <div v-for="figure in figures" :key="figure.key" class="sales-overview__figure">
                    <dt class="sales-overview__label">{{ figure.label }}</dt>
                    <dd class="sales-overview__value tabular">{{ figure.value }}</dd>
                    <dd v-if="figure.change" class="sales-overview__detail"><ChangeMark v-bind="figure.change" /></dd>
                    <template v-for="(detail, index) in figure.details" :key="detail">
                        <dd class="sales-overview__detail">{{ detail }}</dd>
                        <dd v-if="index === 0 && figure.detailChange" class="sales-overview__detail"><ChangeMark v-bind="figure.detailChange" /></dd>
                    </template>
                </div>
            </dl>
            <p v-if="compared" class="sales-overview__note">{{ t('reports-overview.compared', { period: compared }) }}</p>
            <p class="sales-overview__note">{{ t('reports-overview.beforeCharges') }} <a href="/dashboard">{{ t('reports-overview.netResult') }}</a></p>
            <Notice v-if="report.totals.unknownCostRevenue > 0" tone="warning">
                {{ t('reports-overview.unknownCost', { revenue: formatCents(report.totals.unknownCostRevenue) }) }}
                <template #action><a href="/products?purchase-price=missing">{{ t('reports-overview.withoutCost') }}</a></template>
            </Notice>
            <SalesByCategory :categories="report.categories" :totals="report.totals" />
            <FormDisclosure :title="t('reports.analysis.how.title')">
                <p v-for="rule in ['margin', 'revenue', 'basket', 'discounts', 'sleeping', 'comparison']" :key="rule" class="sales-overview__how">{{ t(`reports-overview.how.${rule}`) }}</p>
            </FormDisclosure>
        </div>
    </BaseCard>
</template>

<style scoped>
.sales-overview__body { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.sales-overview__figures { display: grid; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); gap: var(--space-4); margin: 0; }
.sales-overview__figure { display: flex; flex-direction: column; gap: var(--space-1); min-width: 0; }
.sales-overview__label { color: var(--color-muted); font-size: var(--font-size-sm); }
.sales-overview__value { margin: 0; color: var(--color-ink); font-family: var(--font-display); font-size: var(--font-size-2xl); line-height: 1.2; }
.sales-overview__detail { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); text-wrap: balance; }
.sales-overview__note, .sales-overview__how { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); line-height: 1.5; }
</style>
