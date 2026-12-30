<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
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
import { useDiscountRuleForm } from '../../../application/useDiscountRuleForm.ts';
import { emptyCondition, toPayload } from '../../../domain/discountRuleForm.ts';
import { rowKey } from '../../composables/useRowKey.ts';
import { describePeriod, describeRange, describeRule } from '../../composables/discountWording.ts';
import { formatDate } from '../../../i18n/useDate.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import type { DiscountRule, DiscountRulePayload } from '../../../domain/discountRule.ts';
import type { TargetCategory } from '../../../domain/discountTargets.ts';
import type { ProductChoice } from '../../../domain/product.ts';
import { present } from '../../../domain/present.ts';

const props = withDefaults(defineProps<{
    rule?: DiscountRule | null | undefined;
    products: ProductChoice[];
    categories: TargetCategory[];
    submit: (payload: DiscountRulePayload) => Promise<unknown>;
}>(), { rule: null });
const emit = defineEmits<{ saved: [name: string]; cancel: [] }>();
const { t } = useI18n();

const ACTIONS = [
    { value: 'fixedPrice', label: 'discounts.form.fixedPrice', valueLabel: 'discounts.form.itemsPrice' },
    { value: 'amountOff', label: 'discounts.form.amountOff', valueLabel: 'discounts.form.discountAmount' },
    { value: 'percentOff', label: 'discounts.form.percentOff', valueLabel: 'discounts.form.percent' },
];

const { form, action, pricing, reset } = useDiscountRuleForm(props.rule, () => props.products);
const { saving, errors, run } = useFormSubmit();
const isEditing = computed(() => props.rule !== null);

const valueLabel = computed(() => t(form.manual && form.actionKind === 'fixedPrice' ? 'discounts.form.orderPrice' : present(ACTIONS.find((option) => option.value === form.actionKind)).valueLabel));

const summary = computed(() => describeRule({ manual: form.manual, conditions: form.conditions, action: action.value }, props.categories, props.products));

const conditionError = (index: number) => errors.value[`conditions[${index}].quantity`] ?? errors.value[`conditions[${index}].targets`];

const conditionsEl = ref<HTMLElement | null>(null);
async function addCondition() {
    form.conditions.push(emptyCondition());
    await nextTick();
    [...(conditionsEl.value?.querySelectorAll('.condition-editor') ?? [])].at(-1)?.querySelector<HTMLElement>('[role="combobox"]')?.focus();
}

const periodOpen = ref(false);
watch(errors, (current) => {
    if (current['startsOn'] || current['endsOn']) periodOpen.value = true;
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

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => form);
</script>

<template>
    <form class="discount-rule-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />

            <FormSection>
                <FormField :label="t('discounts.form.name')" :error="errors['name']">
                    <input v-model="form.name" type="text" :placeholder="t('discounts.form.namePlaceholder')">
                </FormField>
                <div class="discount-rule-form__application">
                    <label class="discount-rule-form__switch"><BaseSwitch v-model="form.manual" /> {{ t('discounts.form.manual') }}</label>
                    <span class="discount-rule-form__aside">{{ t('discounts.form.manualAside') }}</span>
                </div>
            </FormSection>

            <FormSection v-if="!form.manual" :title="t('discounts.form.conditionsTitle')" :description="t('discounts.form.conditionsDescription')">
                <div ref="conditionsEl" class="discount-rule-form__conditions">
                    <template v-for="(condition, index) in form.conditions" :key="rowKey(condition)">
                        <div v-if="index > 0" class="discount-rule-form__and" aria-hidden="true">{{ t('discounts.form.and').toUpperCase() }}</div>
                        <ConditionEditor
                            :model-value="condition"
                            @update:model-value="(updated) => (form.conditions[index] = updated)"
                            :products="products"
                            :categories="categories"
                            :index="index"
                            :errors="errors"
                            :error="conditionError(index)"
                            :removable="form.conditions.length > 1"
                            @remove="form.conditions.splice(index, 1)"
                        />
                    </template>
                </div>
                <p v-if="errors['conditions']" class="discount-rule-form__condition-error" role="alert">{{ errors['conditions'] }}</p>
                <BaseButton variant="ghost" class="discount-rule-form__add" @click="addCondition">
                    <Plus size="1rem" aria-hidden="true" /> {{ t('discounts.form.addCondition') }}
                </BaseButton>
            </FormSection>

            <FormSection :title="t('discounts.form.then')">
                <p v-if="pricing" class="discount-rule-form__fact" data-test="discount-rule-pricing">
                    {{ t('discounts.form.pricing', { regular: describeRange(pricing.regular), saving: describeRange(pricing.saving) }) }}
                    <template v-if="pricing.day"> · {{ t('discounts.list.pricedOn', { date: formatDate(pricing.day) }) }}</template>
                </p>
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
                <p v-if="summary" class="discount-rule-form__summary" data-test="discount-rule-summary">{{ summary }}</p>
            </FormSection>

            <FormDisclosure v-model:open="periodOpen" :title="t('discounts.form.period')" :summary="periodSummary">
                <FormRow>
                    <FormField as="group" optional :label="t('discounts.form.startsOn')" :error="errors['startsOn']">
                        <BaseDatePicker :disabled="saving" v-model="form.startsOn" :aria-label="t('discounts.form.validFrom')" />
                    </FormField>
                    <FormField as="group" optional :label="t('discounts.form.endsOn')" :error="errors['endsOn']">
                        <BaseDatePicker :disabled="saving" v-model="form.endsOn" :aria-label="t('discounts.form.validUntil')" />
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

.discount-rule-form__conditions { display: flex; flex-direction: column; gap: var(--space-2); }
.discount-rule-form__and { display: flex; align-items: center; gap: var(--space-3); color: var(--color-muted); font-size: var(--font-size-xs); font-weight: 600; letter-spacing: 0.06rem; }
.discount-rule-form__and::before,
.discount-rule-form__and::after { content: ''; flex: 1; border-top: 0.0625rem solid var(--color-border); }
.discount-rule-form__condition-error { margin: 0; color: var(--color-danger); font-size: var(--font-size-md); }
.discount-rule-form__add { align-self: flex-start; }

.discount-rule-form__value { display: flex; align-items: center; gap: var(--space-2); max-width: 11rem; }
.discount-rule-form__unit { color: var(--color-muted); }
.discount-rule-form__fact { margin: 0; font-size: var(--font-size-md); color: var(--color-muted); }
.discount-rule-form__summary { overflow-wrap: anywhere; margin: 0; padding: var(--space-2) var(--space-3); border-radius: var(--radius); background: var(--color-bg); color: var(--color-muted); font-size: var(--font-size-md); }

.discount-rule-form__application { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.discount-rule-form__switch { display: flex; align-items: center; gap: var(--space-2); font-size: var(--font-size-md); cursor: pointer; }
.discount-rule-form__aside { color: var(--color-muted); font-size: var(--font-size-sm); }
.discount-rule-form__kinds { display: flex; flex-wrap: wrap; gap: var(--space-1); }
</style>
