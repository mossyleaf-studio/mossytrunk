<script setup>
import { computed, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import SelectionBar from '../ui/SelectionBar.vue';
import SupplierOrderGroup from './SupplierOrderGroup.vue';
import SupplierOrderLineRows from './SupplierOrderLineRows.vue';
import { balanceOf, lineKey, moveLines, moveToNewGroup, removeLine, ungroup } from '../../composables/supplierOrderGroups.ts';

const { t } = useI18n();

const props = defineProps({
    currency: { type: String, required: true },
    received: { type: Boolean, default: false },
    errors: { type: Object, required: true },
    prices: { type: Array, required: true },
    unitCosts: { type: Array, required: true },
    subtotal: { type: Number, required: true },
});
const lines = defineModel('lines', { type: Array, required: true });
const groups = defineModel('groups', { type: Array, required: true });

const root = ref(null);
const selected = ref([]);
const rowProps = computed(() => ({ selected: selected.value, prices: props.prices, unitCosts: props.unitCosts, currency: props.currency, received: props.received, errors: props.errors }));

const indicesOf = (id) => lines.value.flatMap((line, index) => (line.group === id ? [index] : []));
const itemsOf = (id) => indicesOf(id).reduce((sum, index) => sum + (lines.value[index].quantity ?? 0), 0);
const loose = computed(() => lines.value.flatMap((line, index) => (line.group ? [] : [index])));
const picked = computed(() => lines.value.flatMap((line, index) => (selected.value.includes(lineKey(line)) ? [index] : [])));
const joinable = computed(() => groups.value.filter((group) => picked.value.some((index) => lines.value[index].group !== group.id)));
const releasable = computed(() => picked.value.some((index) => lines.value[index].group));
const titleOf = (group) => t('purchasing.form.group.defaultName', { n: groups.value.indexOf(group) + 1 });
const balanceFor = (group) => balanceOf(group, lines.value, props.prices);
const grouped = () => ({ lines: lines.value, groups: groups.value });

const toggle = (key) => { selected.value = selected.value.includes(key) ? selected.value.filter((other) => other !== key) : [...selected.value, key]; };
const remove = (index) => { selected.value = selected.value.filter((key) => key !== lineKey(lines.value[index])); removeLine(grouped(), index); };

async function focusAfter(selector) {
    selected.value = [];
    await nextTick();
    root.value.querySelector(selector)?.focus();
}

const groupPrice = (id) => `[data-group-price="${id}"] input`;
const newGroup = () => focusAfter(groupPrice(moveToNewGroup(grouped(), picked.value).id));
const addTo = (group) => { moveLines(grouped(), picked.value, group.id); return focusAfter(groupPrice(group.id)); };

function release() {
    const first = lineKey(lines.value[picked.value.find((index) => lines.value[index].group)]);
    moveLines(grouped(), picked.value, null);
    return focusAfter(`[data-line-price="${lines.value.findIndex((line) => lineKey(line) === first)}"] input`);
}

function dissolve(group) {
    const first = lineKey(lines.value[indicesOf(group.id)[0]]);
    ungroup(grouped(), group.id);
    return focusAfter(`[data-line-price="${lines.value.findIndex((line) => lineKey(line) === first)}"] input`);
}
</script>

<template>
    <div ref="root" :class="['supplier-order-lines', { 'supplier-order-lines--received': received }]">
        <p v-if="!lines.length" class="supplier-order-lines__empty">{{ t('purchasing.form.emptyLines') }}</p>
        <template v-else>
            <p v-if="lines.length > 1" class="supplier-order-lines__hint">{{ t('purchasing.form.group.hint') }}</p>
            <SupplierOrderGroup
                v-for="group in groups"
                :id="group.id"
                :key="group.id"
                v-model:price="group.price"
                :title="titleOf(group)"
                :balance="balanceFor(group)"
                :line-count="indicesOf(group.id).length"
                :item-count="itemsOf(group.id)"
                :currency="currency"
                :price-error="errors[`groups.${group.id}.price`]"
                @ungroup="dissolve(group)"
            >
                <SupplierOrderLineRows v-model:lines="lines" :indices="indicesOf(group.id)" v-bind="rowProps" @toggle="toggle" @remove="remove" />
            </SupplierOrderGroup>
            <p v-if="groups.length && loose.length" class="supplier-order-lines__ungrouped">{{ t('purchasing.form.group.none') }}</p>
            <SupplierOrderLineRows v-if="loose.length" v-model:lines="lines" :indices="loose" v-bind="rowProps" @toggle="toggle" @remove="remove" />
            <p class="supplier-order-lines__subtotal"><span>{{ t('purchasing.form.products') }}</span> <MoneyAmount class="supplier-order-lines__amount" :cents="subtotal" :currency="currency" /></p>
            <SelectionBar class="supplier-order-lines__bar" :count="picked.length" :summary="t('purchasing.form.group.selected', { count: picked.length }, picked.length)" @clear="selected = []">
                <BaseButton variant="secondary" @click="newGroup">{{ t('purchasing.form.group.new') }}</BaseButton>
                <BaseButton v-for="group in joinable" :key="group.id" variant="secondary" @click="addTo(group)">{{ t('purchasing.form.group.addTo', { group: titleOf(group) }) }}</BaseButton>
                <BaseButton v-if="releasable" variant="secondary" @click="release">{{ t('purchasing.form.group.release') }}</BaseButton>
            </SelectionBar>
        </template>
        <p v-if="errors.lines" class="supplier-order-lines__error" role="alert">{{ errors.lines }}</p>
    </div>
</template>

<style scoped>
.supplier-order-lines {
    --supplier-order-tracks: 1.125rem minmax(0, 1fr) 6rem 6.5rem 2rem;
    display: flex;
    flex-direction: column;
    gap: var(--space-3);
}

.supplier-order-lines--received { --supplier-order-tracks: 1.125rem minmax(0, 1fr) 6rem 6rem 6.5rem 2rem; }

@media (max-width: 40rem) {
    .supplier-order-lines { --supplier-order-tracks: 1.125rem minmax(0, 1fr) minmax(0, 1.5fr) 2rem; }
    .supplier-order-lines--received { --supplier-order-tracks: 1.125rem repeat(2, minmax(0, 1fr)) minmax(0, 1.5fr) 2rem; }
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

.supplier-order-lines__amount { font-size: 1.125rem; }

.supplier-order-lines__error { display: block; margin: 0; color: var(--color-danger); font-size: var(--font-size-sm); }

.supplier-order-lines .supplier-order-lines__bar {
    bottom: calc(2.375rem + 2 * var(--space-4) + var(--space-2));
    flex-wrap: wrap;
    max-width: 100%;
}
</style>
