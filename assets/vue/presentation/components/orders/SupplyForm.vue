<script setup lang="ts">
import { reactive } from 'vue';
import { useI18n } from 'vue-i18n';
import { Plus, X } from '@lucide/vue';
import BaseButton from '../ui/BaseButton.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormSection from '../ui/FormSection.vue';
import IconButton from '../ui/IconButton.vue';
import { rowKey } from '../../composables/useRowKey.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { MAX_QUANTITY } from '../../../domain/orderDraft.ts';
import type { SuppliesPayload } from '../../../domain/orderPayload.ts';
import type { Product } from '../../../domain/product.ts';

const props = withDefaults(defineProps<{
    supplies: Pick<Product, 'id' | 'name' | 'variants'>[];
    intro?: string | null | undefined;
    submit: (payload: SuppliesPayload) => Promise<{ updated: number }>;
}>(), { intro: null });
const emit = defineEmits<{ saved: [updated: number]; cancel: [] }>();
const { t } = useI18n();

const variantsOf = (supplyId: string) => props.supplies.find((supply) => supply.id === supplyId)?.variants ?? [];
interface SupplyLineState {
    supplyId: string;
    variant: string | null;
    quantity: number | null | undefined;
}

const lineFor = (supplyId: string): SupplyLineState => ({ supplyId, variant: variantsOf(supplyId)[0] ?? null, quantity: 1 });
const lines = reactive([lineFor(props.supplies[0]?.id ?? '')]);
const { saving, errors, run } = useFormSubmit();

const supplyOptions = props.supplies.map((supply) => ({ value: supply.id, label: supply.name }));
const variantOptions = (line: SupplyLineState) => variantsOf(line.supplyId).map((variant) => ({ value: variant, label: variant }));
const numbered = (key: string, index: number) => (index === 0 ? t(key) : `${t(key)} ${index + 1}`);
const lineError = (index: number) => ['supplyId', 'variant', 'quantity'].map((field) => errors.value[`supplies[${index}].${field}`]).find(Boolean);

function choose(line: SupplyLineState, supplyId: string) {
    Object.assign(line, lineFor(supplyId), { quantity: line.quantity });
}

function addLine() {
    const unused = props.supplies.find((supply) => !lines.some((line) => line.supplyId === supply.id)) ?? props.supplies[0];
    lines.push(lineFor(unused?.id ?? ''));
}

async function onSubmit() {
    await run(async () => {
        const result = await props.submit({ supplies: lines.map((line) => ({ supplyId: line.supplyId, variant: line.variant, quantity: line.quantity ?? 0 })) });
        emit('saved', result.updated);
    });
}

const dirty = defineModel<boolean>('dirty', { default: false });
useFormDirty(dirty, () => lines);
</script>

<template>
    <form class="supply-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <FormSection :description="intro ?? undefined">
                <ol class="supply-form__lines">
                    <li v-for="(line, index) in lines" :key="rowKey(line)" class="supply-form__line">
                        <BaseSelect
                            :model-value="line.supplyId"
                            :options="supplyOptions"
                            :aria-label="numbered('orders.supplies.supply', index)"
                            class="supply-form__supply"
                            @update:model-value="(supplyId) => choose(line, supplyId)"
                        />
                        <BaseSelect
                            v-if="variantsOf(line.supplyId).length"
                            :model-value="line.variant ?? ''"
                            :options="variantOptions(line)"
                            :aria-label="numbered('orders.supplies.variant', index)"
                            @update:model-value="(variant) => (line.variant = variant)"
                        />
                        <BaseNumberField v-model="line.quantity" :min="1" :max="MAX_QUANTITY" :label="numbered('orders.supplies.quantity', index)" class="supply-form__quantity" />
                        <IconButton
                            v-if="lines.length > 1"
                            :icon="X"
                            :label="t('orders.supplies.removeLine', { number: index + 1 })"
                            @click="lines.splice(index, 1)"
                        />
                        <span v-if="lineError(index)" class="supply-form__error" role="alert">{{ lineError(index) }}</span>
                    </li>
                </ol>
                <BaseButton variant="ghost" class="supply-form__add" @click="addLine">
                    <Plus size="1rem" aria-hidden="true" /> {{ t('orders.supplies.addLine') }}
                </BaseButton>
            </FormSection>
            <FormActions sticky>
                <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
                <BaseButton type="submit" :loading="saving">{{ t('orders.supplies.submit') }}</BaseButton>
            </FormActions>
        </fieldset>
    </form>
</template>

<style scoped>
.supply-form { display: flex; flex-direction: column; gap: var(--space-5); }
.supply-form__lines { display: flex; flex-direction: column; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.supply-form__line { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.supply-form__supply { flex: 1 1 14rem; min-width: 0; }
.supply-form__quantity { width: 8rem; }
.supply-form__error { flex-basis: 100%; color: var(--color-danger); font-size: var(--font-size-md); }
.supply-form__add { align-self: flex-start; }
</style>
