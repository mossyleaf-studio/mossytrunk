<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCheckbox from '../ui/BaseCheckbox.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormSection from '../ui/FormSection.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import OrderDraftLines from './OrderDraftLines.vue';
import OrderLinePicker from './OrderLinePicker.vue';
import { useDraftLines } from '../../../application/useDraftLines.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { formatCents } from '../../../i18n/useMoney.ts';
import { amountPaid, worthOf } from '../../../domain/splitLine.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import type { OrderLine } from '../../../domain/order.ts';
import type { SplitLinePayload } from '../../../domain/orderPayload.ts';
import type { ProductChoice } from '../../../domain/product.ts';

const props = withDefaults(defineProps<{
    line: OrderLine;
    others?: OrderLine[];
    products: ProductChoice[];
    submit: (payload: SplitLinePayload) => Promise<unknown>;
}>(), { others: () => [] });
const emit = defineEmits<{ saved: []; cancel: [] }>();
const { t } = useI18n();
const draft = useDraftLines();
const { saving, errors, run } = useFormSubmit();

const worth = computed(() => worthOf(draft.lines, props.products));
const alongWith = ref<string[]>([]);
const paid = computed(() => amountPaid(props.line, props.others, alongWith.value));
const gap = computed(() => worth.value - paid.value);

function include(other: OrderLine, checked: boolean) {
    alongWith.value = checked ? [...alongWith.value, other.id] : alongWith.value.filter((id) => id !== other.id);
}

async function onSubmit() {
    await run(async () => {
        await props.submit({ lines: draft.requested(), alongWith: alongWith.value });
        emit('saved');
    });
}

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => [draft.lines, alongWith.value]);
</script>

<template>
    <form class="split-line-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <div v-if="others.length" class="split-line-form__along">
                <label v-for="other in others" :key="other.id" class="split-line-form__other">
                    <BaseCheckbox :model-value="alongWith.includes(other.id)" @update:model-value="include(other, $event)" />
                    {{ t('orders.split.alongWith', { label: other.label, amount: formatCents(other.total) }) }}
                </label>
            </div>
            <FormSection :description="t('orders.split.intro')">
                <OrderLinePicker :products="products" @add="draft.add" />
                <OrderDraftLines :lines="draft.lines" :products="products" @quantity="draft.setQuantity" @remove="draft.remove" />
            </FormSection>
            <dl class="split-line-form__summary" data-test="split-summary">
                <div class="split-line-form__row">
                    <dt>{{ t('orders.split.paid') }}</dt>
                    <dd><MoneyAmount :cents="paid" /></dd>
                </div>
                <div class="split-line-form__row">
                    <dt>{{ t('orders.split.worth') }}</dt>
                    <dd><MoneyAmount :cents="worth" /></dd>
                </div>
                <div v-if="draft.lines.length && gap > 0" class="split-line-form__row split-line-form__row--discount">
                    <dt>{{ t('orders.split.discount') }}</dt>
                    <dd>− <MoneyAmount :cents="gap" /></dd>
                </div>
            </dl>
            <p v-if="draft.lines.length && gap < 0" class="split-line-form__warning" role="alert">{{ t('orders.split.worthLess') }}</p>
            <p v-else-if="draft.lines.length && gap > 0" class="split-line-form__hint">{{ t('orders.split.discountHint') }}</p>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving" :disabled="draft.lines.length === 0">{{ t('orders.split.save') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.split-line-form { display: flex; flex-direction: column; gap: var(--space-5); }
.split-line-form__along { display: flex; flex-direction: column; gap: var(--space-2); }
.split-line-form__other { display: flex; align-items: center; gap: var(--space-2); overflow-wrap: anywhere; cursor: pointer; }
.split-line-form__summary { display: flex; flex-direction: column; gap: var(--space-1); margin: 0; }
.split-line-form__row { display: flex; justify-content: space-between; gap: var(--space-3); }
.split-line-form__row dd { margin: 0; }
.split-line-form__row--discount { color: var(--color-success); }
.split-line-form__warning { margin: 0; color: var(--color-danger); font-size: var(--font-size-md); }
.split-line-form__hint { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
</style>
