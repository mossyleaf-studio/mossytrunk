<script setup lang="ts">
import { computed } from 'vue';
import { CalendarRange, Pencil, Trash2 } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseSwitch from '../ui/BaseSwitch.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import DataTable from '../ui/DataTable.vue';
import EmptyState from '../ui/EmptyState.vue';
import IconButton from '../ui/IconButton.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import CategoryMark from '../ui/CategoryMark.vue';
import { describeAction, describePeriod, describeRange, targetColor, targetLabel } from '../../composables/discountWording.ts';
import { pricingDay, regularPrice, savingOn } from '../../../domain/rulePrice.ts';
import { formatDate } from '../../../i18n/useDate.ts';
import type { DiscountRule, DiscountRuleTarget } from '../../../domain/discountRule.ts';
import type { TargetCategory } from '../../../domain/discountTargets.ts';
import type { ProductChoice } from '../../../domain/product.ts';

const props = withDefaults(defineProps<{
    rules: DiscountRule[];
    products: ProductChoice[];
    categories?: TargetCategory[];
    title: string;
    selectedId?: string | null | undefined;
}>(), { categories: () => [], selectedId: null });
const emit = defineEmits<{ edit: [rule: DiscountRule]; toggle: [rule: DiscountRule, active: boolean]; remove: [rule: DiscountRule] }>();
const { t } = useI18n();

const targetKey = (target: DiscountRuleTarget) => `${target.kind}-${target.id}-${target.collectionId}-${target.variant}`;
const conditionKey = (condition: DiscountRule['conditions'][number]) => condition.targets.map(targetKey).join('|');

function savingOf(rule: DiscountRule) {
    const day = pricingDay(rule.startsOn, rule.endsOn);
    const regular = regularPrice(props.products, rule.conditions, day);
    if (!regular) {
        return null;
    }
    return {
        pricedOn: day ? t('discounts.list.pricedOn', { date: formatDate(day) }) : null,
        regular: describeRange(regular),
        saved: describeRange({ min: savingOn(regular.min, rule.action), max: savingOn(regular.max, rule.action) }),
    };
}

const savings = computed(() => new Map(props.rules.map((rule) => [rule.id, savingOf(rule)])));
</script>

<template>
    <DataTable fixed class="discount-rule-list" :items="rules">
        <template #head>
            <tr>
                <th class="discount-rule-list__col-name">{{ title }}</th>
                <th>{{ t('discounts.list.conditionsToAction') }}</th>
                <th class="discount-rule-list__col-figure data-table__cell--number">{{ t('discounts.list.regularPrice') }}</th>
                <th class="discount-rule-list__col-figure data-table__cell--number">{{ t('discounts.list.customerSaving') }}</th>
                <th class="discount-rule-list__col-actions data-table__cell--actions">{{ t('discounts.list.active') }}</th>
            </tr>
        </template>
        <template #default="{ rows }">
            <tr v-if="rules.length === 0">
                <td colspan="5"><EmptyState>{{ t('discounts.list.empty') }}</EmptyState></td>
            </tr>
            <tr
                v-for="rule in rows"
                :key="rule.id"
                :class="['discount-rule-list__row', { 'discount-rule-list__row--selected': rule.id === selectedId }]"
                :data-test="`discount-rule-${rule.name}`"
            >
                <td>
                    <span class="discount-rule-list__name" :title="rule.name">{{ rule.name }}</span>
                    <span class="discount-rule-list__period">
                        <CalendarRange size="0.875rem" aria-hidden="true" />
                        {{ describePeriod(rule.startsOn, rule.endsOn) }}
                        <StatusBadge v-if="rule.status === 'upcoming'">{{ t('discounts.status.upcoming') }}</StatusBadge>
                    </span>
                </td>
                <td>
                    <p class="discount-rule-list__deal">
                        <span v-if="rule.manual" class="discount-rule-list__chip">{{ t('discounts.list.manual') }}</span>
                        <template v-for="(condition, index) in rule.conditions" :key="conditionKey(condition)">
                            <span v-if="index > 0" class="discount-rule-list__muted">+</span>
                            <span class="discount-rule-list__chip">
                                <strong class="discount-rule-list__quantity">{{ condition.quantity }} ×</strong>{{ ' ' }}
                                <template v-for="(target, position) in condition.targets" :key="targetKey(target)">
                                    <span v-if="position > 0" class="discount-rule-list__muted">{{ t('discounts.list.or') }}</span>{{ ' ' }}
                                    <span class="discount-rule-list__target">
                                        <CategoryMark :color="targetColor(target, categories, products)" />{{ ' ' }}
                                        <span class="discount-rule-list__label" :title="targetLabel(target, categories, products)">{{ targetLabel(target, categories, products) }}</span>{{ ' ' }}
                                    </span>
                                </template>
                            </span>
                        </template>
                        <span class="discount-rule-list__muted" aria-hidden="true">→</span>
                        <span class="discount-rule-list__chip discount-rule-list__action">{{ describeAction(rule.action) }}</span>
                    </p>
                </td>
                <td class="data-table__cell--number discount-rule-list__col-figure">
                    <template v-if="savings.get(rule.id)">
                        <span class="discount-rule-list__caption" aria-hidden="true">{{ t('discounts.list.regularPrice') }}</span>
                        {{ savings.get(rule.id)?.regular }}
                        <span v-if="savings.get(rule.id)?.pricedOn" class="discount-rule-list__priced-on">{{ savings.get(rule.id)?.pricedOn }}</span>
                    </template>
                </td>
                <td class="data-table__cell--number discount-rule-list__col-figure discount-rule-list__saved">
                    <template v-if="savings.get(rule.id)"><span class="discount-rule-list__caption" aria-hidden="true">{{ t('discounts.list.customerSaving') }}</span>{{ savings.get(rule.id)?.saved }}</template>
                </td>
                <td class="data-table__cell--actions">
                    <BaseSwitch
                        v-if="rule.status !== 'expired'"
                        :model-value="rule.status === 'running'"
                        :aria-label="t('discounts.list.active')"
                        :title="rule.status === 'running' ? t('discounts.list.stop') : t('discounts.list.start')"
                        @update:model-value="emit('toggle', rule, $event)"
                    />
                    <span v-else class="discount-rule-list__muted">{{ t('discounts.status.expired') }}</span>
                    <IconButton :icon="Pencil" :label="t('discounts.list.edit', { name: rule.name })" @click="emit('edit', rule)" />
                    <ConfirmButton
                        destructive
                        :icon="Trash2"
                        :label="t('discounts.list.remove', { name: rule.name })"
                        :confirm-label="t('discounts.list.removeConfirm')"
                        :message="t('discounts.list.removeMessage')"
                        @confirm="emit('remove', rule)"
                    />
                </td>
            </tr>
        </template>
    </DataTable>
</template>

<style scoped>
.discount-rule-list { container-type: inline-size; }
.discount-rule-list :deep(.data-table__table) { min-width: 0; }
.discount-rule-list__col-name { width: 18%; }
.discount-rule-list__col-figure { width: 10rem; }
.discount-rule-list .discount-rule-list__col-figure { padding-inline: var(--space-3); }
.discount-rule-list__col-actions { width: 9rem; }
.discount-rule-list:where(:not(:has([role='switch']))) .discount-rule-list__col-actions { width: 11rem; }

.discount-rule-list__row > td { height: 4rem; padding-block: var(--space-2); }
.discount-rule-list__row--selected { background: var(--color-accent-soft); }

.discount-rule-list__name { display: block; overflow: hidden; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
.discount-rule-list__period { display: inline-flex; align-items: center; gap: var(--space-1); color: var(--color-muted); font-size: var(--font-size-sm); }

.discount-rule-list__deal { display: flex; flex-wrap: wrap; min-width: 0; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--font-size-md); }

.discount-rule-list__chip {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    max-width: 100%;
    min-width: 0;
    gap: var(--space-1) var(--space-2);
    padding: var(--space-1) var(--space-3);
    border: 0.0625rem solid var(--color-border);
    border-radius: var(--radius-pill);
    background: var(--color-surface);
}

.discount-rule-list__quantity { font-variant-numeric: tabular-nums; white-space: nowrap; }
.discount-rule-list__target { display: inline-flex; align-items: center; gap: var(--space-1); max-width: 100%; min-width: 0; white-space: nowrap; }
.discount-rule-list__label { min-width: 0; overflow: hidden; text-overflow: ellipsis; }
.discount-rule-list__muted { color: var(--color-muted); white-space: nowrap; }
.discount-rule-list__action { font-weight: 600; white-space: nowrap; }
.discount-rule-list__saved { font-weight: 600; color: var(--color-ink); }
.discount-rule-list__priced-on { display: block; color: var(--color-muted); font-size: var(--font-size-xs); font-weight: 400; }
.discount-rule-list__caption { display: none; }

@container (width < 55rem) {
    .discount-rule-list :deep(table),
    .discount-rule-list :deep(thead),
    .discount-rule-list :deep(tbody) { display: block; }
    .discount-rule-list tr > th:first-child { flex-basis: 100%; height: auto; padding: 0; border: none; box-shadow: none; }
    .discount-rule-list tr > th:not(:first-child) { position: absolute; width: 0.0625rem; height: 0.0625rem; overflow: hidden; clip-path: inset(50%); }
    .discount-rule-list tr { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-4); padding: var(--space-3) var(--space-2); border-bottom: 0.0625rem solid var(--color-border); }
    .discount-rule-list tr > td { height: auto; min-width: 0; padding: 0; border: none; }
    .discount-rule-list tr > td:first-child,
    .discount-rule-list tr > td:nth-child(2),
    .discount-rule-list tr > td:last-child { flex-basis: 100%; }
    .discount-rule-list tr > .discount-rule-list__col-figure { width: auto; padding: 0; text-align: left; }
    .discount-rule-list tr > .discount-rule-list__col-figure:empty { display: none; }
    .discount-rule-list__name { overflow-wrap: anywhere; white-space: normal; }
    .discount-rule-list__caption { display: inline; margin-right: var(--space-1); color: var(--color-muted); font-weight: 400; }
}
</style>
