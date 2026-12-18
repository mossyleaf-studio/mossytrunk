<script setup>
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { Plus } from '@lucide/vue';
import { ToggleGroupItem } from 'reka-ui';
import BaseButton from '../ui/BaseButton.vue';
import BaseDatePicker from '../ui/BaseDatePicker.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import BaseSwitch from '../ui/BaseSwitch.vue';
import ChoiceGroup from '../ui/ChoiceGroup.vue';
import FormActions from '../ui/FormActions.vue';
import FormDisclosure from '../ui/FormDisclosure.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import ConditionEditor from './ConditionEditor.vue';
import { conditionError, emptyCondition, toPayload, useDiscountRuleForm } from '../../composables/useDiscountRuleForm.js';
import { rowKey } from '../../composables/useRowKey.ts';
import { describePeriod, describeRange } from '../../composables/useRulePrice.js';
import { formatDate } from '../../composables/useDate.js';
import { useFormSubmit } from '../../composables/useFormSubmit.js';
import { useFormDirty } from '../../composables/useFormDirty.ts';

const props = defineProps({
    rule: { type: Object, default: null },
    products: { type: Array, required: true },
    types: { type: Array, required: true },
    submit: { type: Function, required: true },
});
const emit = defineEmits(['saved', 'cancel']);
const { t } = useI18n();

const ACTIONS = [
    { value: 'fixedPrice', label: 'discounts.form.fixedPrice', valueLabel: 'discounts.form.itemsPrice' },
    { value: 'amountOff', label: 'discounts.form.amountOff', valueLabel: 'discounts.form.discountAmount' },
    { value: 'percentOff', label: 'discounts.form.percentOff', valueLabel: 'discounts.form.percent' },
];

const { form, pricing, reset } = useDiscountRuleForm(props.rule, () => props.products);
const { saving, errors, run } = useFormSubmit();
const isEditing = computed(() => props.rule !== null);

const valueLabel = computed(() => t(form.manual && form.actionKind === 'fixedPrice' ? 'discounts.form.orderPrice' : ACTIONS.find((option) => option.value === form.actionKind).valueLabel));

const periodOpen = ref(false);
watch(errors, (current) => {
    if (current.startsOn || current.endsOn) periodOpen.value = true;
});
const periodSummary = computed(() => describePeriod(form.startsOn, form.endsOn, 'discounts.form.always'));

async function onSubmit() {
    await run(async () => {
        await props.submit(toPayload(form));
        emit('saved', form.name);
        if (!isEditing.value) {
            reset();
        }
    });
}

const dirty = defineModel('dirty', { type: Boolean, default: false });
useFormDirty(dirty, () => form);
</script>

<template>
    <form class="discount-rule-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />

            <FormSection>
                <FormField :label="t('discounts.form.name')" :error="errors.name">
                    <input v-model="form.name" type="text" :placeholder="t('discounts.form.namePlaceholder')">
                </FormField>
                <div class="discount-rule-form__application">
                    <label class="discount-rule-form__switch"><BaseSwitch v-model="form.manual" /> {{ t('discounts.form.manual') }}</label>
                    <span class="discount-rule-form__aside">{{ t('discounts.form.manualAside') }}</span>
                </div>
            </FormSection>

            <FormSection v-if="!form.manual" :title="t('discounts.form.conditions')" :description="t('discounts.form.conditionsHint')">
                <ol class="discount-rule-form__conditions">
                    <ConditionEditor
                        v-for="(condition, index) in form.conditions"
                        :key="rowKey(condition)"
                        v-model="form.conditions[index]"
                        :products="products"
                        :types="types"
                        :index="index"
                        :errors="errors"
                        :error="conditionError(errors, index)"
                        :removable="form.conditions.length > 1"
                        @remove="form.conditions.splice(index, 1)"
                    />
                </ol>
                <p v-if="errors.conditions" class="discount-rule-form__condition-error" role="alert">{{ errors.conditions }}</p>
                <BaseButton variant="ghost" class="discount-rule-form__add" @click="form.conditions.push(emptyCondition())">
                    <Plus size="1rem" aria-hidden="true" /> {{ t('discounts.form.addCondition') }}
                </BaseButton>
            </FormSection>

            <FormSection :title="t('discounts.form.action')">
                <ChoiceGroup v-model="form.actionKind" class="discount-rule-form__kinds" :aria-label="t('discounts.form.actionKind')">
                    <ToggleGroupItem v-for="option in ACTIONS" :key="option.value" :value="option.value" class="chip">{{ t(option.label) }}</ToggleGroupItem>
                </ChoiceGroup>
                <FormField v-if="form.actionKind === 'percentOff'" as="group" :label="valueLabel" :error="errors['action.value'] ?? errors['action.kind']">
                    <span class="discount-rule-form__value">
                        <BaseNumberField v-model="form.percent" :min="0" :max="100" :step="0.5" :label="valueLabel" />
                        <span class="discount-rule-form__unit" aria-hidden="true">%</span>
                    </span>
                </FormField>
                <FormField v-else :label="valueLabel" :error="errors['action.value'] ?? errors['action.kind']">
                    <BaseMoneyField v-model="form.amount" class="discount-rule-form__value" />
                </FormField>
                <FormField v-if="pricing" as="group" :label="t('discounts.form.customerPrice')">
                    <p class="discount-rule-form__fact" data-test="discount-rule-pricing">
                        <i18n-t keypath="discounts.form.pricing" scope="global">
                            <template #customer><strong>{{ describeRange(pricing.customer) }}</strong></template>
                            <template #regular>{{ describeRange(pricing.regular) }}</template>
                        </i18n-t>
                        <span v-if="pricing.day" class="discount-rule-form__priced-on">{{ t('discounts.list.pricedOn', { date: formatDate(pricing.day) }) }}</span>
                    </p>
                </FormField>
            </FormSection>

            <FormDisclosure v-model:open="periodOpen" :title="t('discounts.form.period')" :summary="periodSummary">
                <FormRow>
                    <FormField as="group" optional :label="t('discounts.form.startsOn')" :error="errors.startsOn">
                        <BaseDatePicker v-model="form.startsOn" :aria-label="t('discounts.form.validFrom')" />
                    </FormField>
                    <FormField as="group" optional :label="t('discounts.form.endsOn')" :error="errors.endsOn">
                        <BaseDatePicker v-model="form.endsOn" :aria-label="t('discounts.form.validUntil')" />
                    </FormField>
                </FormRow>
            </FormDisclosure>

            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ isEditing ? t('discounts.form.save') : t('discounts.form.create') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.discount-rule-form { display: flex; flex-direction: column; gap: var(--space-5); }

.discount-rule-form__conditions { display: flex; flex-direction: column; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.discount-rule-form__condition-error { margin: 0; color: var(--color-danger); font-size: var(--font-size-md); }
.discount-rule-form__add { align-self: flex-start; }

.discount-rule-form__value { display: flex; align-items: center; gap: var(--space-2); max-width: 11rem; }
.discount-rule-form__unit { color: var(--color-muted); }
.discount-rule-form__fact { margin: 0; padding-top: 0.5625rem; font-size: var(--font-size-md); color: var(--color-muted); }
.discount-rule-form__fact strong { color: var(--color-ink); font-weight: 600; }

.discount-rule-form__application { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.discount-rule-form__switch { display: flex; align-items: center; gap: var(--space-2); font-size: var(--font-size-md); cursor: pointer; }
.discount-rule-form__aside { color: var(--color-muted); font-size: var(--font-size-sm); }
.discount-rule-form__kinds { display: flex; flex-wrap: wrap; gap: var(--space-1); }

.discount-rule-form__priced-on { display: block; color: var(--color-muted); font-size: var(--font-size-xs); }
</style>
