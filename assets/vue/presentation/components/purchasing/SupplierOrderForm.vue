<script setup lang="ts">
import { computed, nextTick, reactive, ref } from 'vue';
import { ToggleGroupItem } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import type { Category, ProductChoice } from '../../../domain/product.ts';
import type { Currency, SupplierOrder, SupplierOrderPayload } from '../../../domain/supplierOrder.ts';
import BaseButton from '../ui/BaseButton.vue';
import BaseDatePicker from '../ui/BaseDatePicker.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import ChoiceGroup from '../ui/ChoiceGroup.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import NewProductModal from './NewProductModal.vue';
import PurchaseLinePicker from './PurchaseLinePicker.vue';
import SupplierOrderLines from './SupplierOrderLines.vue';
import SupplierSelect from './SupplierSelect.vue';
import { formatCents } from '../../../i18n/useMoney.ts';
import { localDay } from '../../../domain/days.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { toCents } from '../../../domain/cents.ts';
import { addLines, groupLines, validate, type AddedLine } from '../../../domain/supplierOrderGroups.ts';
import { toPayload, type SupplierOrderForm } from '../../../domain/supplierOrderPayload.ts';
import { useSupplierOrderDraft } from '../../../application/useSupplierOrderDraft.ts';
import { BY_DISCOUNT, BY_PAID, useSupplierOrderPricing } from '../../../application/useSupplierOrderPricing.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import type { Supplier, SupplierPayload } from '../../../domain/supplier.ts';

const { t } = useI18n();

const props = withDefaults(defineProps<{
    order?: SupplierOrder | undefined;
    products: ProductChoice[];
    categories: Category[];
    suppliers: Supplier[];
    supplierId?: string;
    saveSupplier: (id: string | null, payload: SupplierPayload) => Promise<Supplier>;
    submit: (payload: SupplierOrderPayload) => Promise<unknown>;
    reloadProducts: () => Promise<unknown>;
}>(), { order: undefined, supplierId: '' });
const emit = defineEmits<{ saved: []; cancel: [] }>();

const blank = (): SupplierOrderForm => ({ supplierId: props.supplierId, orderedOn: localDay(), receivedOn: null, supplierReference: '', lines: [], groups: [], discount: toCents(0), deliveryFees: toCents(0), currency: 'EUR', exchangeRate: 1 });
const fromOrder = (order: SupplierOrder): SupplierOrderForm => ({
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
const submits = ref(0);
const received = computed(() => props.order?.status === 'received');
const { adjustBy, paid, prices, subtotal, paidTooHigh, discount, total, dollars, inEuros, unitCosts } = useSupplierOrderPricing(form);
const { restored: draftRestored, otherKept: otherDraftKept, discard: discardDraft, forget: forgetDraft } = useSupplierOrderDraft({ form, adjustBy, paid, blank, supplierId: props.supplierId, enabled: !props.order });

const formElement = ref<HTMLFormElement>();
const productOpen = ref(false);
const pickerMode = ref('product');
const pickedProductId = ref('');

function onProductCreated(id: string) {
    pickerMode.value = 'product';
    pickedProductId.value = id;
}

const CURRENCIES: Currency[] = ['EUR', 'USD'];
const currencyOptions = computed(() => CURRENCIES.map((code) => ({ value: code, label: t(`purchasing.form.currencies.${code}`) })));
const rateFormat = { maximumFractionDigits: 6 };

const onAdd = ({ lines, grouped }: { lines: AddedLine[]; grouped: boolean }) => addLines(form, lines, grouped, received.value);

const priceMessages = () => ({
    linePrice: t('purchasing.form.errors.linePrice'),
    groupPrice: t('purchasing.form.errors.groupPrice'),
    form: t('purchasing.form.errors.unbalanced'),
});

const errors = computed(() => ({ ...serverErrors.value, ...(attempted.value ? validate(form, priceMessages()) : {}) }));
const FIRST_FAULT = '.supplier-order-lines [role=alert], .supplier-order-group--red';

async function onSubmit() {
    if (paidTooHigh.value) return;
    attempted.value = true;
    if (Object.keys(validate(form, priceMessages())).length) {
        await nextTick();
        formElement.value?.querySelector(FIRST_FAULT)?.scrollIntoView({ block: 'center' });
        return;
    }
    await run(async () => {
        await props.submit(toPayload(form, { received: received.value, discount: discount.value }));
        forgetDraft();
        emit('saved');
    });
    submits.value += 1;
}

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => [form, adjustBy.value, paid.value], { tracked: !!props.order });
</script>

<template>
    <form ref="formElement" class="supplier-order-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" :submits="submits" />
            <p v-if="draftRestored" class="supplier-order-form__draft" role="status">
                {{ t('purchasing.form.draftRestored') }}
                <BaseButton variant="ghost" @click="discardDraft">{{ t('purchasing.form.draftDiscard') }}</BaseButton>
            </p>
            <p v-if="otherDraftKept" class="supplier-order-form__draft" role="status">{{ t('purchasing.form.draftKept') }}</p>

            <FormSection :title="t('purchasing.form.orderSection')">
                <FormRow>
                    <FormField as="group" :label="t('purchasing.form.supplier')" :error="errors['supplierId']">
                        <SupplierSelect v-model="form.supplierId" :suppliers="suppliers" :save="saveSupplier" />
                    </FormField>
                    <FormField :label="t('purchasing.form.supplierReference')" :error="errors['supplierReference']" :hint="t('purchasing.form.supplierReferenceHint')" optional>
                        <input v-model="form.supplierReference" type="text" maxlength="100" autocomplete="off">
                    </FormField>
                </FormRow>
                <FormRow :tracks="received ? '1 1' : '1'">
                    <FormField as="group" :label="t('purchasing.form.orderedOn')" :error="errors['orderedOn']">
                        <BaseDatePicker :disabled="saving" required v-model="form.orderedOn" :aria-label="t('purchasing.form.orderedOn')" />
                    </FormField>
                    <FormField v-if="received" as="group" :label="t('purchasing.form.receivedOn')" :error="errors['receivedOn']">
                        <BaseDatePicker :disabled="saving" required :model-value="form.receivedOn ?? ''" :aria-label="t('purchasing.form.receivedOn')" @update:model-value="form.receivedOn = $event" />
                    </FormField>
                </FormRow>
            </FormSection>

            <FormSection :title="t('purchasing.form.orderedProducts')" :description="received ? t('purchasing.form.receivedHint') : undefined">
                <FormRow :tracks="dollars ? '1 1' : '1'">
                    <FormField as="group" :label="t('purchasing.form.currency')" :error="errors['currency']">
                        <BaseSelect v-model="form.currency" :options="currencyOptions" :aria-label="t('purchasing.form.currency')" />
                    </FormField>
                    <FormField v-if="dollars" as="group" :label="t('purchasing.form.exchangeRate')" :error="errors['exchangeRate']" :aside="t('purchasing.form.exchangeRateAside')">
                        <BaseNumberField v-model="form.exchangeRate" :min="0" :step="0.01" :step-snapping="false" :format-options="rateFormat" :label="t('purchasing.form.exchangeRate')" />
                    </FormField>
                </FormRow>
                <PurchaseLinePicker v-model:mode="pickerMode" v-model:product-id="pickedProductId" :products="products" :categories="categories" @add="onAdd" @create="productOpen = true" />
                <SupplierOrderLines v-model:lines="form.lines" v-model:groups="form.groups" :currency="form.currency" :received="received" :errors="errors" :prices="prices" :unit-costs="unitCosts" :subtotal="subtotal" />
            </FormSection>

            <FormSection :title="t('purchasing.form.extras')" :description="t('purchasing.form.extrasHint')">
                <FormField :label="t('purchasing.form.deliveryFees')" :error="errors['deliveryFees']">
                    <BaseMoneyField v-model="form.deliveryFees" :currency="form.currency" class="control--short" />
                </FormField>
                <div class="supplier-order-form__adjust">
                    <FormField as="group" :label="t('purchasing.form.adjustBy')">
                        <ChoiceGroup v-model="adjustBy" class="segmented" :aria-label="t('purchasing.form.adjustBy')">
                            <ToggleGroupItem :value="BY_DISCOUNT" class="segmented__item">{{ t('purchasing.form.byDiscount') }}</ToggleGroupItem>
                            <ToggleGroupItem :value="BY_PAID" class="segmented__item">{{ t('purchasing.form.byPaid') }}</ToggleGroupItem>
                        </ChoiceGroup>
                    </FormField>
                    <FormField v-if="adjustBy === BY_DISCOUNT" :label="t('purchasing.form.discount')" :error="errors['discount']">
                        <BaseMoneyField v-model="form.discount" :currency="form.currency" class="control--short" />
                    </FormField>
                    <template v-else>
                        <FormField :label="t('purchasing.form.paid')" :error="errors['paid'] ?? errors['discount'] ?? (paidTooHigh ? t('purchasing.form.paidTooHigh') : undefined)" :hint="t('purchasing.form.paidHint')">
                            <BaseMoneyField v-model="paid" :currency="form.currency" class="control--short" />
                        </FormField>
                        <p class="supplier-order-form__deduced">{{ t('purchasing.form.discountFromPaid') }} <MoneyAmount :cents="discount" :currency="form.currency" /></p>
                    </template>
                </div>
                <p class="supplier-order-form__total">{{ t('purchasing.form.totalPaid') }} <strong><MoneyAmount :cents="total" :currency="form.currency" /></strong>
                    <span v-if="dollars" class="supplier-order-form__in-euros">{{ t('purchasing.form.inEuros', { amount: formatCents(inEuros(total)) }) }}</span></p>
            </FormSection>

            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ order ? t('purchasing.form.save') : t('purchasing.form.place') }}</BaseButton>
            </FormActions>
        </fieldset>
        <NewProductModal v-model:open="productOpen" :categories="categories" :reload="reloadProducts" @created="onProductCreated" />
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

.supplier-order-form__total strong { font-family: var(--font-display); font-size: var(--font-size-xl); font-weight: 400; color: var(--color-ink); font-variant-numeric: tabular-nums; }
.supplier-order-form__draft { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); margin: 0; padding: var(--space-2) var(--space-3); border-radius: var(--radius); background: var(--color-accent-soft); font-size: var(--font-size-md); }
.supplier-order-form__in-euros { color: var(--color-muted); font-size: var(--font-size-sm); }
.supplier-order-form__adjust { display: flex; flex-direction: column; gap: var(--space-2); }
.supplier-order-form__deduced { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
</style>
