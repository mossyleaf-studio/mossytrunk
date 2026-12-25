<script setup lang="ts">
import { computed } from 'vue';
import { VisuallyHidden } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import DataTable from '../ui/DataTable.vue';
import type { AnalysisProduct, ProductsAnalysis } from '../../../domain/productReport.ts';

const props = defineProps<{
    product: AnalysisProduct;
    analysis: ProductsAnalysis;
}>();
const { t } = useI18n();

const slots = computed(() => [
    ...props.analysis.events.map((event, index) => ({ key: event.id, name: event.name, units: props.product.byEvent[index] ?? null })),
    ...(props.analysis.offEventOrders > 0 ? [{ key: 'off', name: t('reports-sheet.where.offEvent'), units: props.product.offEvent }] : []),
]);
const highest = computed(() => Math.max(1, ...slots.value.map((slot) => slot.units ?? 0)));
const absent = computed(() => slots.value.some((slot) => slot.units === null));
</script>

<template>
    <section v-if="slots.length" class="sheet-events" aria-labelledby="sheet-events-title">
        <h3 id="sheet-events-title" class="subheading">{{ t('reports-sheet.where.title') }}</h3>
        <DataTable fit dense :items="slots">
            <template #head>
                <tr>
                    <th>{{ t('reports-sheet.where.event') }}</th>
                    <th class="sheet-events__col-track"><VisuallyHidden>{{ t('reports-sheet.where.share') }}</VisuallyHidden></th>
                    <th class="data-table__cell--number">{{ t('reports-sheet.where.sold') }}</th>
                </tr>
            </template>
            <template #default="{ rows }">
                <tr v-for="slot in rows" :key="slot.key">
                    <td class="sheet-events__name">{{ slot.name }}</td>
                    <td>
                        <span class="sheet-events__track" aria-hidden="true">
                            <span v-if="slot.units" class="sheet-events__bar" :style="{ width: `${(slot.units / highest) * 100}%` }" />
                        </span>
                    </td>
                    <td class="data-table__cell--number">{{ slot.units ?? '—' }}</td>
                </tr>
            </template>
        </DataTable>
        <p v-if="absent" class="sheet-events__note">{{ t('reports-sheet.where.absent') }}</p>
    </section>
</template>

<style scoped>
.sheet-events { display: flex; flex-direction: column; gap: var(--space-2); padding-top: var(--space-4); border-top: 0.0625rem solid var(--color-border); }

.sheet-events__col-track { width: 40%; }
.sheet-events__name { color: var(--color-ink); overflow-wrap: anywhere; }
.sheet-events__track { display: block; height: 0.5rem; border-left: 0.0625rem solid var(--color-border-strong); }
.sheet-events__bar { display: block; height: 100%; min-width: 0.25rem; background: var(--color-accent); border-radius: 0 var(--radius-sm) var(--radius-sm) 0; }
.sheet-events__note { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
