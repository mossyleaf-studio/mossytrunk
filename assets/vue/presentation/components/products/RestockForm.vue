<script setup lang="ts">
import { computed, reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import FormRow from '../ui/FormRow.vue';
import FormSection from '../ui/FormSection.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { prorate } from '../../../domain/cents.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import type { Cents } from '../../../domain/cents.ts';
import type { Product } from '../../../domain/product.ts';
import type { StockEntryPayload } from '../../../domain/stock.ts';

const props = withDefaults(defineProps<{
    product: Product;
    variant?: string | undefined;
    submit: (entry: StockEntryPayload) => Promise<unknown>;
}>(), { variant: undefined });
const emit = defineEmits<{ saved: [entry: { quantity: number; variant: string | null }]; cancel: [] }>();
const { t } = useI18n();

const form = reactive<{ variant: string; quantity: number | null | undefined; totalPaid: Cents | null }>({ variant: props.variant ?? props.product.variants[0] ?? '', quantity: 1, totalPaid: null });
const { saving, errors, run } = useFormSubmit();

const variantOptions = computed(() => props.product.variants.map((variant) => ({ value: variant, label: variant })));
const unitCost = computed(() => (typeof form.quantity === 'number' && form.quantity > 0 && form.totalPaid !== null ? prorate(form.totalPaid, 1, form.quantity) : null));

function onSubmit() {
    return run(async () => {
        await props.submit({
            productId: props.product.id,
            variant: form.variant || null,
            quantity: form.quantity ?? 0,
            totalPaid: form.totalPaid,
        });
        emit('saved', { quantity: form.quantity ?? 0, variant: form.variant || null });
    });
}

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => form);
</script>

<template>
    <form class="restock-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />

            <FormSection>
                <FormRow>
                    <FormField v-if="product.variants.length" as="group" :label="t('products.restock.variant')" :error="errors['variant']">
                        <BaseSelect v-model="form.variant" :options="variantOptions" :aria-label="t('products.restock.variant')" />
                    </FormField>
                    <FormField as="group" :label="t('products.restock.quantity')" :error="errors['quantity']">
                        <BaseNumberField v-model="form.quantity" :min="1" :label="t('products.restock.quantity')" />
                    </FormField>
                </FormRow>
                <FormRow>
                    <FormField :label="t('products.restock.totalPaid')" :error="errors['totalPaid']">
                        <BaseMoneyField v-model="form.totalPaid" />
                    </FormField>
                    <FormField as="group" :label="t('products.restock.unitCost')">
                        <p class="restock-form__fact">
                            <MoneyAmount v-if="unitCost !== null" :cents="unitCost" />
                            <template v-else>—</template>
                        </p>
                    </FormField>
                </FormRow>
            </FormSection>

            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ t('products.restock.submit') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.restock-form { display: flex; flex-direction: column; gap: var(--space-5); }
.restock-form__fact { display: flex; align-items: center; min-height: 2.375rem; margin: 0; font-size: var(--font-size-md); font-variant-numeric: tabular-nums; color: var(--color-text); }
</style>
