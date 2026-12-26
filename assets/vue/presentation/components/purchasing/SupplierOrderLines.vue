<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import SelectionBar from '../ui/SelectionBar.vue';
import SupplierOrderGroup from './SupplierOrderGroup.vue';
import SupplierOrderLineRows from './SupplierOrderLineRows.vue';
import { balanceOf, membersOf } from '../../../domain/supplierOrderGroups.ts';
import { itemsOf, looseIndices } from '../../../domain/supplierOrderSelection.ts';
import { useLineSelection } from '../../composables/useLineSelection.ts';
import type { Cents } from '../../../domain/cents.ts';
import type { Currency, SupplierOrderFormLine } from '../../../domain/supplierOrder.ts';
import type { PriceGroup } from '../../../domain/supplierOrderGroups.ts';
import type { FieldErrors } from '../../composables/useFormSubmit.ts';

const { t } = useI18n();

const props = withDefaults(defineProps<{
    currency: Currency;
    received?: boolean | undefined;
    errors: FieldErrors;
    prices: (Cents | null)[];
    unitCosts: Cents[];
    subtotal: Cents;
}>(), { received: false });
const lines = defineModel<SupplierOrderFormLine[]>('lines', { required: true });
const groups = defineModel<PriceGroup[]>('groups', { required: true });

const root = ref<HTMLElement | null>(null);
const { selected, picked, joinable, releasable, toggle, remove, newGroup, addTo, release, dissolve } = useLineSelection(lines, groups);
const rowProps = computed(() => ({ selected: selected.value, prices: props.prices, unitCosts: props.unitCosts, currency: props.currency, received: props.received, errors: props.errors }));

const loose = computed(() => looseIndices(lines.value));
const titleOf = (group: PriceGroup) => t('purchasing.form.group.defaultName', { n: groups.value.indexOf(group) + 1 });
const joinTargets = computed(() => joinable.value.map((group) => ({ id: group.id, label: t('purchasing.form.group.addTo', { group: titleOf(group) }) })));
const balanceFor = (group: PriceGroup) => balanceOf(group, lines.value, props.prices);

async function focusOn(selector: string) {
    await nextTick();
    root.value?.querySelector<HTMLElement>(selector)?.focus();
}

const focusGroupPrice = (id: string) => focusOn(`[data-group-price="${id}"] input`);
const focusLinePrice = (index: number) => focusOn(`[data-line-price="${index}"] input`);
</script>

<template>
    <div ref="root" :class="['supplier-order-lines', { 'supplier-order-lines--received': received }]">
        <p v-if="!lines.length" class="supplier-order-lines__empty">{{ t('purchasing.form.emptyLines') }}</p>
        <template v-else>
            <p v-if="!picked.length && lines.length > 1" class="supplier-order-lines__hint">{{ t('purchasing.form.group.hint') }}</p>
            <SupplierOrderGroup
                v-for="group in groups"
                :id="group.id"
                :key="group.id"
                v-model:price="group.price"
                :title="titleOf(group)"
                :balance="balanceFor(group)"
                :line-count="membersOf(lines, group.id).length"
                :item-count="itemsOf(lines, group.id)"
                :currency="currency"
                :price-error="errors[`groups.${group.id}.price`]"
                @ungroup="focusLinePrice(dissolve(group.id))"
            >
                <SupplierOrderLineRows v-model:lines="lines" :indices="membersOf(lines, group.id)" v-bind="rowProps" @toggle="toggle" @remove="remove" />
            </SupplierOrderGroup>
            <p v-if="groups.length && loose.length" class="supplier-order-lines__ungrouped">{{ t('purchasing.form.group.none') }}</p>
            <SupplierOrderLineRows v-if="loose.length" v-model:lines="lines" :indices="loose" v-bind="rowProps" @toggle="toggle" @remove="remove" />
            <p class="supplier-order-lines__subtotal"><span>{{ t('purchasing.form.products') }}</span> <MoneyAmount class="supplier-order-lines__amount" :cents="subtotal" :currency="currency" /></p>
            <SelectionBar :open="picked.length > 0" :summary="t('purchasing.form.group.selected', { count: picked.length }, picked.length)" @clear="selected = []">
                <BaseButton variant="secondary" @click="focusGroupPrice(newGroup())">{{ t('purchasing.form.group.new') }}</BaseButton>
                <BaseButton v-for="target in joinTargets" :key="target.id" variant="secondary" @click="focusGroupPrice(addTo(target.id))">{{ target.label }}</BaseButton>
                <BaseButton v-if="releasable" variant="secondary" @click="focusLinePrice(release())">{{ t('purchasing.form.group.release') }}</BaseButton>
            </SelectionBar>
        </template>
        <p v-if="errors['lines']" class="supplier-order-lines__error" role="alert">{{ errors['lines'] }}</p>
    </div>
</template>

<style scoped>
.supplier-order-lines {
    --supplier-order-tracks: 1.125rem minmax(0, 1fr) 9.5rem 10.5rem 2rem;
    --selection-bar-bottom: var(--form-actions-height);
    display: flex;
    flex-direction: column;
    gap: var(--space-3);
}

.supplier-order-lines--received { --supplier-order-tracks: 1.125rem minmax(0, 1fr) 9.5rem 9.5rem 10.5rem 2rem; }

@media (max-width: 56rem) {
    .supplier-order-lines,
    .supplier-order-lines--received { --supplier-order-tracks: 1.125rem minmax(0, 1fr) 2rem; }
}

.supplier-order-lines__empty { margin: 0; padding: var(--space-3); border-radius: var(--radius); background: var(--color-bg); color: var(--color-muted); font-size: var(--font-size-md); }

.supplier-order-lines__hint { margin: 0 0 calc(-1 * var(--space-1)); color: var(--color-muted); font-size: var(--font-size-sm); }

.supplier-order-lines__ungrouped {
    margin: var(--space-2) 0 0;
    color: var(--color-muted);
    font-size: var(--font-size-sm);
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.supplier-order-lines__subtotal {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    margin: 0;
    padding-top: var(--space-4);
    border-top: 0.0625rem solid var(--color-border-strong);
    color: var(--color-ink);
    font-size: var(--font-size-md);
    font-variant-numeric: tabular-nums;
    font-weight: 600;
}

.supplier-order-lines__amount { font-size: var(--font-size-lg); }

.supplier-order-lines__error { display: block; margin: 0; color: var(--color-danger); font-size: var(--font-size-sm); }

</style>
