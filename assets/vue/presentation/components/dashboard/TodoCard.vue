<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { Brush, CalendarClock, PackageMinus, Truck, TriangleAlert } from '@lucide/vue';
import BaseCard from '../ui/BaseCard.vue';
import { formatDate } from '../../../i18n/useDate.ts';
import { dueOf } from '../../../domain/agenda.ts';
import { orderRestockUrl } from '../../composables/planningLinks.ts';
import { useRelativeDay } from '../../../i18n/useRelativeDay.ts';
import { todoRows } from '../../../domain/todoRows.ts';
import type { Planning } from '../../../domain/planning.ts';
import type { DashboardChecks, ProductKind, TodoRow } from '../../../domain/todoRows.ts';

const props = withDefaults(defineProps<{
    planning?: Planning | null | undefined;
    dashboard?: DashboardChecks | null | undefined;
}>(), { planning: null, dashboard: null });
const { t } = useI18n();
const relativeDay = useRelativeDay();

const rows = computed(() => todoRows(props.planning, props.dashboard));
const today = computed(() => props.planning?.today ?? '');

const ICONS = { overdue: TriangleAlert, commission: Brush, step: CalendarClock, restock: Truck, more: CalendarClock, cost: TriangleAlert, stock: PackageMinus };
const tone = (row: TodoRow) => ('late' in row && row.late ? 'danger' : 'warning');
const eventName = (item: { event: { name: string } | null }) => item.event?.name;

const productsUrl = (row: { productKind: ProductKind }, filter: string) => `/products?${filter}${row.productKind === 'supply' ? '&kind=supply' : ''}`;

function stockSentence({ out, low }: { out: number; low: number }) {
    return [out > 0 ? t('dashboard.todo.outOfStock', out) : null, low > 0 ? t('dashboard.todo.lowOnStock', low) : null].filter(Boolean).join(', ');
}
</script>

<template>
    <BaseCard v-if="rows.length" class="todo-card" :title="t('dashboard.todo.title')">
        <ul class="todo-card__rows">
            <li v-for="row in rows" :key="row.key" :class="['todo-card__row', `todo-card__row--${tone(row)}`]">
                <component :is="ICONS[row.kind]" class="todo-card__icon" size="1rem" aria-hidden="true" />

                <template v-if="row.kind === 'overdue'">
                    <span class="todo-card__sentence">{{ t('dashboard.todo.overdue', row.count) }}</span>
                    <span class="todo-card__context">{{ t('dashboard.todo.overdueContext') }}</span>
                    <a class="todo-card__link" href="/planning" :aria-label="t('dashboard.todo.seePlanning')">{{ t('dashboard.todo.planningLink') }}</a>
                </template>

                <template v-else-if="row.kind === 'step'">
                    <span class="todo-card__sentence">{{ row.item.label }}</span>
                    <span class="todo-card__context">
                        <template v-if="row.late">{{ t('dashboard.todo.late') }} · </template>{{ row.item.owner.name }} → {{ eventName(row.item) ?? t('planning.timeline.releaseOn', { day: formatDate(row.item.release.day) }) }} ·
                        <time :datetime="dueOf(row.item)" :title="formatDate(dueOf(row.item))">{{ relativeDay(today, dueOf(row.item)) }}</time>
                    </span>
                    <a class="todo-card__link" href="/planning" :aria-label="t('dashboard.todo.seePlanning')">{{ t('dashboard.todo.planningLink') }}</a>
                </template>

                <template v-else-if="row.kind === 'commission'">
                    <span class="todo-card__sentence">{{ row.item.title }}</span>
                    <span class="todo-card__context">
                        <template v-if="row.late">{{ t('dashboard.todo.late') }} · </template>{{ t('planning.commission.tag') }} · {{ row.item.customer }} ·
                        <time :datetime="dueOf(row.item)" :title="formatDate(dueOf(row.item))">{{ relativeDay(today, dueOf(row.item)) }}</time>
                    </span>
                    <a class="todo-card__link" :href="`/commissions/${row.item.id}`">{{ t('dashboard.todo.commissionLink') }}</a>
                </template>

                <template v-else-if="row.kind === 'restock'">
                    <span class="todo-card__sentence">{{ t('planning.restock.item.title', { supplier: row.item.supplier.name }) }}</span>
                    <span class="todo-card__context">
                        <template v-if="row.late">{{ t('dashboard.todo.late') }} · </template>{{ row.item.event?.name ?? t('planning.restock.item.target', { day: formatDate(row.item.day) }) }} ·
                        <time :datetime="dueOf(row.item)" :title="formatDate(dueOf(row.item))">{{ relativeDay(today, dueOf(row.item)) }}</time>
                    </span>
                    <a class="todo-card__link" :href="orderRestockUrl(row.item)">{{ t('dashboard.todo.orderLink') }}</a>
                </template>

                <template v-else-if="row.kind === 'more'">
                    <span class="todo-card__sentence">{{ t('dashboard.todo.more', row.count) }}</span>
                    <span class="todo-card__context" />
                    <a class="todo-card__link" href="/planning" :aria-label="t('dashboard.todo.seePlanning')">{{ t('dashboard.todo.planningLink') }}</a>
                </template>

                <template v-else-if="row.kind === 'cost'">
                    <span class="todo-card__sentence">{{ t(`dashboard.todo.withoutCost.${row.productKind}`, row.count) }}</span>
                    <span class="todo-card__context">{{ t('dashboard.todo.withoutCostContext') }}</span>
                    <a class="todo-card__link" :href="productsUrl(row, 'purchase-price=missing')" :aria-label="t(`dashboard.todo.seeWithoutCost.${row.productKind}`)">{{ t('dashboard.todo.seeLink') }}</a>
                </template>

                <template v-else>
                    <span class="todo-card__sentence">{{ stockSentence(row) }}</span>
                    <span class="todo-card__context">{{ t(`dashboard.todo.kinds.${row.productKind}`) }}</span>
                    <a class="todo-card__link" :href="productsUrl(row, 'stock=low')" :aria-label="t(`dashboard.todo.seeLowOnStock.${row.productKind}`)">{{ t('dashboard.todo.restockLink') }}</a>
                </template>
            </li>
        </ul>
    </BaseCard>
</template>

<style scoped>
.todo-card { margin-bottom: var(--space-5); }
.todo-card__rows { margin: 0; padding: 0; list-style: none; }

.todo-card__row {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: var(--space-1) var(--space-3);
    min-height: 2.5rem;
    padding: var(--space-2) 0;
    border-top: 0.0625rem solid var(--color-border);
}

.todo-card__row:first-child { border-top: none; }
.todo-card__icon { flex: none; align-self: center; color: var(--color-warning); }
.todo-card__row--danger .todo-card__icon { color: var(--color-danger); }
.todo-card__sentence { max-width: calc(100% - 1rem - var(--space-3)); color: var(--color-ink); font-weight: 600; overflow-wrap: anywhere; }
.todo-card__context { flex: 1 1 auto; min-width: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.todo-card__link { flex: none; margin-left: auto; font-weight: 600; white-space: nowrap; }
</style>
