<script setup>
import { computed, nextTick, reactive, ref } from 'vue';
import { ToggleGroupItem } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseDatePicker from '../ui/BaseDatePicker.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import ChoiceGroup from '../ui/ChoiceGroup.vue';
import FormActions from '../ui/FormActions.vue';
import FormError from '../ui/FormError.vue';
import FormField from '../ui/FormField.vue';
import FormSection from '../ui/FormSection.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import NewProductModal from './NewProductModal.vue';
import PurchaseLinePicker from './PurchaseLinePicker.vue';
import SupplierOrderLines from './SupplierOrderLines.vue';
import SupplierSelect from './SupplierSelect.vue';
import { formatCents } from '../../composables/useMoney.ts';
import { localDay } from '../../composables/useDate.js';
import { useFormSubmit } from '../../composables/useFormSubmit.js';
import { addLines, groupLines, validate } from '../../composables/supplierOrderGroups.ts';
import { toPayload } from '../../composables/supplierOrderPayload.ts';
import { useSupplierOrderDraft } from '../../composables/useSupplierOrderDraft.js';
import { BY_DISCOUNT, BY_PAID, useSupplierOrderPricing } from '../../composables/useSupplierOrderPricing.js';
import { useFormDirty } from '../../composables/useFormDirty.ts';

const { t } = useI18n();

const props = defineProps({
    order: { type: Object, default: null },
    products: { type: Array, required: true },
    suppliers: { type: Array, required: true },
    supplierId: { type: String, default: '' },
    saveSupplier: { type: Function, required: true },
    submit: { type: Function, required: true },
    reloadProducts: { type: Function, required: true },
});
const emit = defineEmits(['saved', 'cancel']);

const blank = () => ({ supplierId: props.supplierId, orderedOn: localDay(), receivedOn: null, supplierReference: '', lines: [], groups: [], discount: 0, deliveryFees: 0, currency: 'EUR', exchangeRate: 1 });
const fromOrder = (order) => ({
    supplierId: order.supplier.id,
    orderedOn: order.orderedOn,
    receivedOn: order.receivedOn,
    supplierReference: order.supplierReference ?? '',
    ...groupLines(order.lines.map(({ productId, variant, label, orderedQuantity, totalPrice, receivedQuantity, group }) => ({ productId, variant, label, quantity: orderedQuantity, totalPrice, received: receivedQuantity, group }))),
    discount: order.discount,
    deliveryFees: order.deliveryFees,
    currency: order.currency,
    exchangeRate: order.exchangeRate,
});
const form = reactive(props.order ? fromOrder(props.order) : blank());
const { saving, errors: serverErrors, run } = useFormSubmit();
const attempted = ref(false);
const received = computed(() => props.order?.status === 'received');
const { adjustBy, paid, prices, subtotal, paidTooHigh, discount, total, dollars, inEuros, unitCosts } = useSupplierOrderPricing(form);
const { restored: draftRestored, otherKept: otherDraftKept, discard: discardDraft, forget: forgetDraft } = useSupplierOrderDraft({ form, adjustBy, paid, blank, supplierId: props.supplierId, enabled: !props.order });

const formElement = ref(null);
const productOpen = ref(false);
const pickerMode = ref('product');
const pickedProductId = ref('');

function onProductCreated(id) {
    pickerMode.value = 'product';
    pickedProductId.value = id;
}

const currencyOptions = computed(() => ['EUR', 'USD'].map((code) => ({ value: code, label: t(`purchasing.form.currencies.${code}`) })));
const rateFormat = { maximumFractionDigits: 6 };

const onAdd = ({ lines, group }) => addLines(form, lines, group, received.value);

const priceMessages = () => ({
    linePrice: t('purchasing.form.errors.linePrice'),
    groupName: t('purchasing.form.errors.groupName'),
    duplicateName: t('purchasing.form.errors.duplicateName'),
    groupPrice: t('purchasing.form.errors.groupPrice'),
    form: t('purchasing.form.errors.unbalanced'),
});

const errors = computed(() => ({ ...serverErrors.value, ...(attempted.value ? validate(form, priceMessages()) : {}) }));
const FIRST_FAULT = '.supplier-order-lines [role=alert], .supplier-order-group__status--missing, .supplier-order-group__status--over';

async function onSubmit() {
    if (paidTooHigh.value) return;
    attempted.value = true;
    if (Object.keys(validate(form, priceMessages())).length) {
        await nextTick();
        formElement.value.querySelector(FIRST_FAULT)?.scrollIntoView({ block: 'center' });
        return;
    }
    await run(async () => {
        await props.submit(toPayload(form, { received: received.value, discount: discount.value }));
        forgetDraft();
        emit('saved');
    });
}

const dirty = defineModel('dirty', { type: Boolean, default: false });
useFormDirty(dirty, () => [form, adjustBy.value, paid.value]);
</script>

<template>
    <form ref="formElement" class="supplier-order-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormError v-if="errors.form">{{ errors.form }}</FormError>
            <p v-if="draftRestored" class="supplier-order-form__draft" role="status">
                {{ t('purchasing.form.draftRestored') }}
                <BaseButton variant="ghost" @click="discardDraft">{{ t('purchasing.form.draftDiscard') }}</BaseButton>
            </p>
            <p v-if="otherDraftKept" class="supplier-order-form__draft" role="status">{{ t('purchasing.form.draftKept') }}</p>

            <FormSection>
                <FormField as="group" :label="t('purchasing.form.supplier')" :error="errors.supplierId">
                    <SupplierSelect v-model="form.supplierId" :suppliers="suppliers" :save="saveSupplier" />
                </FormField>
                <FormField as="group" :label="t('purchasing.form.orderedOn')" :error="errors.orderedOn">
                    <div class="control--short"><BaseDatePicker v-model="form.orderedOn" :aria-label="t('purchasing.form.orderedOn')" /></div>
                </FormField>
                <FormField as="group" :label="t('purchasing.form.currency')" :error="errors.currency">
                    <BaseSelect v-model="form.currency" :options="currencyOptions" :aria-label="t('purchasing.form.currency')" class="control--short" />
                </FormField>
                <FormField v-if="dollars" as="group" :label="t('purchasing.form.exchangeRate')" :error="errors.exchangeRate" :hint="t('purchasing.form.exchangeRateHint')">
                    <BaseNumberField v-model="form.exchangeRate" :min="0" :step="0.01" :format-options="rateFormat" :label="t('purchasing.form.exchangeRate')" class="control--short" />
                </FormField>
                <FormField v-if="received" as="group" :label="t('purchasing.form.receivedOn')" :error="errors.receivedOn">
                    <div class="control--short"><BaseDatePicker v-model="form.receivedOn" :aria-label="t('purchasing.form.receivedOn')" /></div>
                </FormField>
                <FormField :label="t('purchasing.form.supplierReference')" :error="errors.supplierReference" :hint="t('purchasing.form.supplierReferenceHint')" optional>
                    <input v-model="form.supplierReference" type="text" maxlength="100" autocomplete="off" class="control--medium">
                </FormField>
            </FormSection>

            <FormSection :title="t('purchasing.form.orderedProducts')" :description="received ? t('purchasing.form.receivedHint') : null">
                <PurchaseLinePicker v-model:mode="pickerMode" v-model:product-id="pickedProductId" :products="products" @add="onAdd" @create="productOpen = true" />
                <SupplierOrderLines v-model:lines="form.lines" v-model:groups="form.groups" :currency="form.currency" :received="received" :errors="errors" :prices="prices" :unit-costs="unitCosts" :subtotal="subtotal" />
            </FormSection>

            <FormSection :title="t('purchasing.form.extras')" :description="t('purchasing.form.extrasHint')">
                <FormField :label="t('purchasing.form.deliveryFees')" :error="errors.deliveryFees">
                    <BaseMoneyField v-model="form.deliveryFees" :currency="form.currency" class="control--short" />
                </FormField>
                <FormField as="group" :label="t('purchasing.form.adjustBy')">
                    <ChoiceGroup v-model="adjustBy" class="supplier-order-form__adjust" :aria-label="t('purchasing.form.adjustBy')">
                        <ToggleGroupItem :value="BY_DISCOUNT" class="supplier-order-form__adjust-mode">{{ t('purchasing.form.byDiscount') }}</ToggleGroupItem>
                        <ToggleGroupItem :value="BY_PAID" class="supplier-order-form__adjust-mode">{{ t('purchasing.form.byPaid') }}</ToggleGroupItem>
                    </ChoiceGroup>
                </FormField>
                <FormField v-if="adjustBy === BY_DISCOUNT" :label="t('purchasing.form.discount')" :error="errors.discount">
                    <BaseMoneyField v-model="form.discount" :currency="form.currency" class="control--short" />
                </FormField>
                <template v-else>
                    <FormField :label="t('purchasing.form.paid')" :error="errors.paid ?? (paidTooHigh ? t('purchasing.form.paidTooHigh') : null)" :hint="t('purchasing.form.paidHint')">
                        <BaseMoneyField v-model="paid" :currency="form.currency" class="control--short" />
                    </FormField>
                    <p class="supplier-order-form__deduced">{{ t('purchasing.form.discountFromPaid') }} <MoneyAmount :cents="discount" :currency="form.currency" /></p>
                </template>
                <p class="supplier-order-form__total">{{ t('purchasing.form.totalPaid') }} <strong><MoneyAmount :cents="total" :currency="form.currency" /></strong>
                    <span v-if="dollars" class="supplier-order-form__in-euros">{{ t('purchasing.form.inEuros', { amount: formatCents(inEuros(total)) }) }}</span></p>
            </FormSection>

            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ order ? t('common.save') : t('purchasing.form.place') }}</BaseButton>
            </FormActions>
        </fieldset>
        <NewProductModal v-model:open="productOpen" :reload="reloadProducts" @created="onProductCreated" />
    </form>
</template>

<style scoped>
.supplier-order-form { display: flex; flex-direction: column; gap: var(--space-5); }
.supplier-order-form__total {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    margin: 0;
    padding-top: var(--space-3);
    border-top: 0.0625rem solid var(--color-border);
    font-size: var(--font-size-md);
    font-weight: 500;
}

.supplier-order-form__total strong { font-family: var(--font-display); font-size: 1.2rem; font-weight: 400; color: var(--color-ink); font-variant-numeric: tabular-nums; }
.supplier-order-form__draft { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); margin: 0; padding: var(--space-2) var(--space-3); border-radius: var(--radius); background: var(--color-accent-soft); font-size: var(--font-size-md); }
.supplier-order-form__in-euros { color: var(--color-muted); font-size: var(--font-size-sm); }
.supplier-order-form__deduced { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.supplier-order-form__adjust { display: inline-flex; align-self: flex-start; border: 0.0625rem solid var(--color-border-strong); border-radius: var(--radius); overflow: hidden; }

.supplier-order-form__adjust-mode {
    min-height: 2.25rem;
    padding: 0 var(--space-3);
    border: none;
    background: var(--color-surface);
    color: var(--color-muted);
    font: inherit;
    font-size: var(--font-size-sm);
    cursor: pointer;
    transition: background var(--transition), color var(--transition);
}

.supplier-order-form__adjust-mode + .supplier-order-form__adjust-mode { border-left: 0.0625rem solid var(--color-border-strong); }
.supplier-order-form__adjust-mode[data-state='on'] { background: var(--color-ink); color: var(--color-surface); }
.supplier-order-form__adjust-mode:focus-visible { outline-offset: -0.125rem; }
</style>
