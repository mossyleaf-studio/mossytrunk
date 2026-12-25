<script setup lang="ts">
import { computed } from 'vue';
import { PackageSearch } from '@lucide/vue';
import { VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import Callout from '../ui/Callout.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import DataTable from '../ui/DataTable.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { formatDateTime } from '../../../i18n/useDate.ts';
import type { StockCheck, StockCheckLine } from '../../../domain/stock.ts';

const props = defineProps<{ checks: StockCheck[] }>();
const emit = defineEmits<{ dismiss: [line: StockCheckLine & { checkId: string; checkedAt: string }] }>();
const { t } = useI18n();

const open = computed(() => props.checks.flatMap((check) => check.lines
    .filter((line) => line.unexplained > 0)
    .map((line) => ({ ...line, checkId: check.id, checkedAt: check.checkedAt }))));
const units = computed(() => open.value.reduce((sum, line) => sum + line.unexplained, 0));
const missedSales = computed(() => open.value.reduce((sum, line) => sum + line.missedSales, 0));
</script>

<template>
    <Callout v-if="open.length" as="section" role="alert" aria-labelledby="stock-discrepancies-title">
        <PackageSearch class="stock-discrepancies__icon" size="1.25rem" aria-hidden="true" />
        <div class="stock-discrepancies__content">
            <i18n-t id="stock-discrepancies-title" keypath="stock.discrepancies.title" :plural="units" tag="h3" class="stock-discrepancies__title" scope="global">
                <template #count>{{ units }}</template>
                <template #amount><MoneyAmount :cents="missedSales" /></template>
            </i18n-t>
            <p class="stock-discrepancies__hint">
                {{ t('stock.discrepancies.hint') }}
            </p>
            <DataTable fit :items="open" class="stock-discrepancies__table">
                <template #head>
                    <tr>
                        <th>{{ t('stock.discrepancies.article') }}</th>
                        <th class="data-table__cell--number">{{ t('stock.discrepancies.missing') }}</th>
                        <th>{{ t('stock.discrepancies.checkedOn') }}</th>
                        <th class="data-table__cell--actions"><VisuallyHidden>{{ t('stock.discrepancies.actions') }}</VisuallyHidden></th>
                    </tr>
                </template>
                <template #default="{ rows }">
                    <tr v-for="line in rows" :key="line.id">
                        <td><strong>{{ line.label }}</strong></td>
                        <td class="data-table__cell--number"><span class="stock-discrepancies__caption" aria-hidden="true">{{ t('stock.discrepancies.missing') }}</span>{{ line.unexplained }}</td>
                        <td><span class="stock-discrepancies__caption" aria-hidden="true">{{ t('stock.discrepancies.checkedOn') }}</span>{{ formatDateTime(line.checkedAt) }}</td>
                        <td class="data-table__cell--actions">
                            <ConfirmButton
                                variant="ghost"
                                :label="t('stock.discrepancies.dismiss')"
                                :title="t('stock.discrepancies.dismissTitle', { label: line.label })"
                                :message="t('stock.discrepancies.dismissMessage')"
                                @confirm="emit('dismiss', line)"
                            />
                        </td>
                    </tr>
                </template>
            </DataTable>
        </div>
    </Callout>
</template>

<style scoped>
.stock-discrepancies__icon { flex: none; color: var(--color-warning); }
.stock-discrepancies__content { flex: 1; min-width: 0; }
.stock-discrepancies__title { margin: 0; color: var(--color-warning); font-size: 1rem; }
.stock-discrepancies__hint { margin: var(--space-1) 0 var(--space-2); color: var(--color-text); font-size: var(--font-size-md); }
.stock-discrepancies__content .data-table th { background: var(--color-warning-soft); }
.stock-discrepancies__table { container-type: inline-size; overflow-wrap: anywhere; }
.stock-discrepancies__caption { display: none; }

@container (max-width: 34rem) {
    .stock-discrepancies__table :deep(table),
    .stock-discrepancies__table :deep(tbody) { display: block; }
    .stock-discrepancies__table :deep(thead) { position: absolute; width: 0.0625rem; height: 0.0625rem; overflow: hidden; clip-path: inset(50%); }
    .stock-discrepancies__table tr { display: flex; flex-wrap: wrap; align-items: baseline; column-gap: var(--space-4); padding: var(--space-2) 0; border-bottom: 0.0625rem solid var(--color-border); }
    .stock-discrepancies__table td { height: auto; padding: 0; border: none; }
    .stock-discrepancies__table td:first-child,
    .stock-discrepancies__table td:last-child { flex-basis: 100%; }
    .stock-discrepancies__caption { display: inline; margin-right: var(--space-1); color: var(--color-muted); }
}
</style>
