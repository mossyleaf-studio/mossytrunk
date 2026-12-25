<script setup lang="ts">
import { computed, nextTick, reactive, ref, useTemplateRef } from 'vue';
import { Check } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import type { ReceivedLinePayload, SupplierOrder, SupplierOrderLine } from '../../../domain/supplierOrder.ts';
import BaseButton from '../ui/BaseButton.vue';
import FieldError from '../ui/FieldError.vue';
import DataTable from '../ui/DataTable.vue';
import FormErrors from '../ui/FormErrors.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import QuantityGap from '../ui/QuantityGap.vue';
import ReceptionCount from './ReceptionCount.vue';
import { inEuros, prorate } from '../../../domain/cents.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';

const { t } = useI18n();

const props = defineProps<{
    order: SupplierOrder;
    submit: (lines: ReceivedLinePayload[]) => Promise<unknown>;
}>();
const emit = defineEmits<{ received: []; cancel: [] }>();

const counts = reactive<Record<string, number | null>>(Object.fromEntries(props.order.lines.map((line) => [line.id, null])));
const step = ref(0);
const reception = useTemplateRef<HTMLElement>('reception');
const { saving, errors, run } = useFormSubmit();

const lines = computed(() => props.order.lines);
const review = computed(() => lines.value.map((line, index) => ({ line, gap: delta(line) ?? undefined, unitCost: realUnitCost(line), error: errors.value[`lines[${index}].received`] })));
const reviewing = computed(() => step.value === lines.value.length);
const current = computed(() => lines.value[step.value] ?? null);
const counted = (line: SupplierOrderLine) => counts[line.id] !== null && counts[line.id] !== undefined;
const allCounted = computed(() => lines.value.every(counted));
const delta = (line: SupplierOrderLine) => {
    const count = counts[line.id];
    return count === null || count === undefined ? null : count - line.orderedQuantity;
};
const gap = (line: SupplierOrderLine) => delta(line) ?? 0;
const realUnitCost = (line: SupplierOrderLine) => {
    const count = counts[line.id];
    return count ? inEuros(prorate(line.landedCost, 1, count), props.order.exchangeRate) : null;
};

function conform() {
    if (!current.value) return;
    counts[current.value.id] = current.value.orderedQuantity;
    next();
}

function next() {
    if (!current.value || counted(current.value)) {
        step.value = Math.min(step.value + 1, lines.value.length);
    }
}

async function enter() {
    const from = step.value;
    next();
    if (step.value === from) return;
    await nextTick();
    reception.value?.querySelector<HTMLElement>(reviewing.value ? '.reception__title' : '.reception__panel input')?.focus();
}

async function validate() {
    await run(async () => {
        await props.submit(lines.value.map((line) => ({ lineId: line.id, received: counts[line.id] })));
        emit('received');
    });
}
</script>

<template>
    <div ref="reception" class="reception">
        <ol class="reception__steps" :aria-label="t('purchasing.reception.steps')">
            <li v-for="(line, index) in lines" :key="line.id">
                <button
                    type="button"
                    :class="['reception__step', { 'reception__step--current': index === step, 'reception__step--done': counted(line) }]"
                    :aria-current="index === step ? 'step' : undefined"
                    @click="step = index"
                >
                    <span class="reception__step-mark">
                        <Check v-if="counted(line)" size="0.75rem" :stroke-width="3" aria-hidden="true" />
                        <template v-else>{{ index + 1 }}</template>
                    </span>
                    <span class="reception__step-label">{{ line.label }}</span>
                    <span v-if="delta(line)" :class="['reception__step-delta', gap(line) > 0 ? 'reception__step-delta--more' : 'reception__step-delta--less']">
                        {{ gap(line) > 0 ? `+${gap(line)}` : gap(line) }}
                    </span>
                </button>
            </li>
            <li>
                <button
                    type="button"
                    :class="['reception__step', { 'reception__step--current': reviewing }]"
                    :disabled="!allCounted"
                    :aria-current="reviewing ? 'step' : undefined"
                    @click="step = lines.length"
                >
                    <span class="reception__step-mark"><Check size="0.75rem" :stroke-width="3" aria-hidden="true" /></span>
                    <span class="reception__step-label">{{ t('purchasing.reception.review') }}</span>
                </button>
            </li>
        </ol>

        <section v-if="current" class="reception__panel" :aria-label="t('purchasing.reception.lineOf', { step: step + 1, total: lines.length })">
            <p class="reception__progress">{{ t('purchasing.reception.lineOf', { step: step + 1, total: lines.length }) }}</p>
            <h3 class="reception__label">{{ current.label }}</h3>

            <dl class="reception__figures">
                <div>
                    <dt>{{ t('purchasing.reception.ordered') }}</dt>
                    <dd>{{ current.orderedQuantity }}</dd>
                </div>
                <div>
                    <dt>{{ t('purchasing.reception.totalCost') }}</dt>
                    <dd>
                        <MoneyAmount :cents="current.landedCost" :currency="order.currency" />
                        <span v-if="current.landedCost !== current.totalPrice" class="reception__planned">{{ t('purchasing.reception.includingShares') }}</span>
                    </dd>
                </div>
                <div>
                    <dt>{{ t('purchasing.reception.unitCost') }}</dt>
                    <dd>
                        <MoneyAmount :cents="realUnitCost(current) ?? current.plannedUnitCost" />
                        <span v-if="realUnitCost(current) !== null && realUnitCost(current) !== current.plannedUnitCost" class="reception__planned">
                            {{ t('purchasing.reception.planned') }} <MoneyAmount :cents="current.plannedUnitCost" />
                        </span>
                    </dd>
                </div>
            </dl>

            <ReceptionCount :key="current.id" v-model="counts[current.id]" :ordered="current.orderedQuantity" @conform="conform" @next="enter" />
            <p v-if="counted(current) && counts[current.id] === 0" class="reception__hint">{{ t('purchasing.reception.nothingHint') }}</p>

            <div class="actions-row">
                <BaseButton variant="ghost" @click="step === 0 ? emit('cancel') : step--">{{ step === 0 ? t('common.cancel') : t('purchasing.reception.previous') }}</BaseButton>
                <BaseButton :disabled="!counted(current)" @click="next">{{ step === lines.length - 1 ? t('purchasing.reception.check') : t('purchasing.reception.next') }}</BaseButton>
            </div>
        </section>

        <section v-else class="reception__panel" :aria-label="t('purchasing.reception.review')">
            <h3 class="reception__label reception__title" tabindex="-1">{{ t('purchasing.reception.reviewTitle') }}</h3>
            <DataTable class="reception__review" fit :items="review">
                <template #head>
                    <tr>
                        <th>{{ t('purchasing.reception.product') }}</th>
                        <th class="data-table__cell--number">{{ t('purchasing.reception.ordered') }}</th>
                        <th class="data-table__cell--number">{{ t('purchasing.reception.received') }}</th>
                        <th class="data-table__cell--number">{{ t('purchasing.reception.realUnitCost') }}</th>
                    </tr>
                </template>
                <template #default="{ rows }">
                    <tr v-for="{ line, gap: lineGap, unitCost, error } in rows" :key="line.id">
                        <td>
                            {{ line.label }}
                            <FieldError v-if="error">{{ error }}</FieldError>
                        </td>
                        <td class="data-table__cell--number">
                            <span class="reception__caption">{{ t('purchasing.reception.ordered') }}</span>
                            {{ line.orderedQuantity }}
                        </td>
                        <td class="data-table__cell--number">
                            <span class="reception__caption">{{ t('purchasing.reception.received') }}</span>
                            <QuantityGap :gap="lineGap" surplus="success" />
                            {{ counts[line.id] }}
                        </td>
                        <td class="data-table__cell--number">
                            <span class="reception__caption">{{ t('purchasing.reception.realUnitCost') }}</span>
                            <MoneyAmount v-if="unitCost !== null" :cents="unitCost" />
                            <span v-else class="reception__muted">{{ t('purchasing.reception.nothingReceived') }}</span>
                        </td>
                    </tr>
                </template>
            </DataTable>
            <p class="reception__hint">{{ t('purchasing.reception.reviewHint') }}</p>
            <FormErrors :errors="errors" />
            <div class="actions-row">
                <BaseButton variant="ghost" @click="step--">{{ t('purchasing.reception.previous') }}</BaseButton>
                <BaseButton :loading="saving" @click="validate">{{ t('purchasing.reception.validate') }}</BaseButton>
            </div>
        </section>
    </div>
</template>

<style scoped>
.reception { display: grid; grid-template-columns: minmax(12rem, 16rem) minmax(0, 1fr); gap: var(--space-5); align-items: start; }

.reception__steps { display: flex; flex-direction: column; gap: 0.125rem; margin: 0; padding: 0; list-style: none; }

.reception__step {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    width: 100%;
    padding: var(--space-2);
    border: none;
    border-radius: var(--radius);
    background: none;
    color: var(--color-muted);
    font: inherit;
    font-size: var(--font-size-md);
    text-align: left;
    cursor: pointer;
    transition: background var(--transition), color var(--transition);
}

.reception__step:hover:not(:disabled) { background: var(--color-bg); }
.reception__step:disabled { cursor: default; opacity: 0.5; }
.reception__step:focus-visible { outline-offset: 0.0625rem; }
.reception__step--current { background: var(--color-accent-soft); color: var(--color-ink); font-weight: 600; }
.reception__step--done { color: var(--color-text); }

.reception__step-mark {
    display: inline-flex;
    flex: none;
    align-items: center;
    justify-content: center;
    width: 1.375rem;
    height: 1.375rem;
    border: 0.0625rem solid var(--color-border-strong);
    border-radius: 50%;
    background: var(--color-surface);
    font-size: var(--font-size-2xs);
    font-variant-numeric: tabular-nums;
}

.reception__step--done .reception__step-mark { border-color: var(--color-accent); background: var(--color-accent); color: var(--color-surface); }
.reception__step-label { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.reception__step-delta { font-size: var(--font-size-xs); font-variant-numeric: tabular-nums; }
.reception__step-delta--more { color: var(--color-warning); }
.reception__step-delta--less { color: var(--color-danger); }

.reception__panel { display: flex; flex-direction: column; gap: var(--space-4); padding: var(--space-5); border: 0.0625rem solid var(--color-border); border-radius: var(--radius); background: var(--color-surface); }
.reception__progress { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.reception__label { margin: calc(-1 * var(--space-3)) 0 0; font-family: var(--font-display); font-size: 1.75rem; font-weight: 400; line-height: 1.2; overflow-wrap: anywhere; }

.reception__figures { display: flex; flex-wrap: wrap; gap: var(--space-4) var(--space-6); margin: 0; }
.reception__figures dt { color: var(--color-muted); font-size: var(--font-size-sm); }
.reception__figures dd { margin: 0; font-size: 1.35rem; font-variant-numeric: tabular-nums; }
.reception__panel td:first-child { min-width: 9rem; overflow-wrap: anywhere; }
.reception__planned { display: block; color: var(--color-muted); font-size: var(--font-size-sm); }

.reception__hint { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.reception__muted { color: var(--color-subtle); }

.reception__review { container-type: inline-size; }
.reception__caption { display: none; }

@container (max-width: 34rem) {
    .reception__review :deep(table),
    .reception__review :deep(tbody) { display: block; }
    .reception__review :deep(thead) { position: absolute; width: 0.0625rem; height: 0.0625rem; overflow: hidden; clip-path: inset(50%); }
    .reception__review tr { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); padding: var(--space-3) 0; border-bottom: 0.0625rem solid var(--color-border); }
    .reception__review tr td { height: auto; padding: 0; border: none; }
    .reception__review tr td:first-child { flex-basis: 100%; }
    .reception__caption { display: inline; margin-right: var(--space-1); color: var(--color-muted); }
}

@media (max-width: 48rem) {
    .reception { grid-template-columns: minmax(0, 1fr); }
}
</style>
