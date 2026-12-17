<script setup>
import { computed, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import MoneyAmount from '../ui/MoneyAmount.vue';
import SupplierOrderGroup from './SupplierOrderGroup.vue';
import SupplierOrderLineRows from './SupplierOrderLineRows.vue';
import { assignLine, balanceOf, moveToNewGroup, removeLine, ungroup } from '../../composables/supplierOrderGroups.ts';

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
const rowProps = computed(() => ({ groups: groups.value, prices: props.prices, unitCosts: props.unitCosts, currency: props.currency, received: props.received, errors: props.errors }));
const NEW_GROUP = '__new__';

const indicesOf = (id) => lines.value.flatMap((line, index) => (line.group === id ? [index] : []));
const loose = computed(() => lines.value.flatMap((line, index) => (line.group ? [] : [index])));
const balanceFor = (group) => balanceOf(group, lines.value, props.prices);
const grouped = () => ({ lines: lines.value, groups: groups.value });

async function move(index, value) {
    if (value !== NEW_GROUP) {
        assignLine(grouped(), index, value || null);
        await nextTick();
        root.value.querySelector(`[data-line-group="${index}"]`)?.focus();
        return;
    }
    const group = moveToNewGroup(grouped(), index, (n) => t('purchasing.form.group.defaultName', { n }));
    await nextTick();
    root.value.querySelector(`#group-name-${group.id}`)?.select();
}

async function dissolve(group) {
    const first = indicesOf(group.id)[0];
    ungroup(grouped(), group.id);
    await nextTick();
    root.value.querySelector(`[data-line-price="${first}"] input`)?.focus();
}
</script>

<template>
    <div ref="root" class="supplier-order-lines">
        <p v-if="!lines.length" class="supplier-order-lines__empty">{{ t('purchasing.form.emptyLines') }}</p>
        <template v-else>
            <SupplierOrderGroup
                v-for="group in groups"
                :id="group.id"
                :key="group.id"
                v-model:name="group.name"
                v-model:price="group.price"
                :balance="balanceFor(group)"
                :currency="currency"
                :name-error="errors[`groups.${group.id}.name`]"
                :price-error="errors[`groups.${group.id}.price`]"
                @ungroup="dissolve(group)"
            >
                <SupplierOrderLineRows v-model:lines="lines" :indices="indicesOf(group.id)" v-bind="rowProps" @move="move" @remove="(index) => removeLine(grouped(), index)" />
            </SupplierOrderGroup>
            <p v-if="groups.length && loose.length" class="supplier-order-lines__ungrouped">{{ t('purchasing.form.group.none') }}</p>
            <SupplierOrderLineRows v-if="loose.length" v-model:lines="lines" :indices="loose" v-bind="rowProps" @move="move" @remove="(index) => removeLine(grouped(), index)" />
            <p class="supplier-order-lines__subtotal"><span>{{ t('purchasing.form.products') }}</span> <MoneyAmount :cents="subtotal" :currency="currency" /></p>
        </template>
        <p v-if="errors.lines" class="supplier-order-lines__error" role="alert">{{ errors.lines }}</p>
    </div>
</template>

<style scoped>
.supplier-order-lines { display: flex; flex-direction: column; gap: var(--space-3); }
.supplier-order-lines__empty { margin: 0; padding: var(--space-3); border-radius: var(--radius); background: var(--color-bg); color: var(--color-muted); font-size: var(--font-size-md); }

.supplier-order-lines__ungrouped {
    margin: var(--space-2) 0 0;
    color: var(--color-muted);
    font-size: var(--font-size-sm);
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.supplier-order-lines__subtotal {
    display: flex;
    justify-content: space-between;
    margin: 0;
    padding: var(--space-2) 0;
    color: var(--color-muted);
    font-size: var(--font-size-md);
    font-variant-numeric: tabular-nums;
}

.supplier-order-lines__error { display: block; margin: 0; color: var(--color-danger); font-size: var(--font-size-sm); }
</style>
