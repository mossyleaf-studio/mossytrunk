<script setup lang="ts">
import { textOr } from '../../../domain/choices.ts';
import { onMounted, ref } from 'vue';
import { RadioGroupRoot } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import EmptyState from '../ui/EmptyState.vue';
import FormActions from '../ui/FormActions.vue';
import FormErrors from '../ui/FormErrors.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import RadioCard from '../ui/RadioCard.vue';
import { formatDate } from '../../../i18n/useDate.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import type { SupplierOrder } from '../../../domain/supplierOrder.ts';
import { present } from '../../../domain/present.ts';

const props = defineProps<{
    order: SupplierOrder;
    orders: () => Promise<SupplierOrder[]>;
    submit: (id: string) => Promise<unknown>;
}>();
const emit = defineEmits<{ merged: [other: SupplierOrder]; cancel: [] }>();
const { t } = useI18n();

const candidates = ref<SupplierOrder[] | null>(null);
const loadError = ref<Error | null>(null);
const chosen = ref('');
const { saving, errors, run } = useFormSubmit('form', { byField: false });

const mergeable = (other: SupplierOrder) => other.id !== props.order.id && other.supplier.id === props.order.supplier.id && other.status === props.order.status;

async function loadCandidates() {
    try {
        candidates.value = (await props.orders()).filter(mergeable);
        loadError.value = null;
    } catch (error) {
        loadError.value = error instanceof Error ? error : new Error(String(error));
        return;
    }
    chosen.value = candidates.value[0]?.id ?? '';
    settle();
}

onMounted(loadCandidates);

async function onSubmit() {
    await run(async () => {
        await props.submit(chosen.value);
        emit('merged', present(candidates.value?.find((other) => other.id === chosen.value)));
    });
}

const dirty = defineModel<boolean>('dirty', { default: false });
const { settle } = useFormDirty(dirty, () => chosen.value);
</script>

<template>
    <form class="merge-supplier-order-form" novalidate @submit.prevent="onSubmit">
        <p class="merge-supplier-order-form__intro">{{ t('purchasing.merge.intro', { reference: order.reference }) }}</p>
        <FormErrors :errors="errors" />
        <LoadFailure v-if="loadError" :error="loadError" @retry="loadCandidates" />
        <EmptyState v-if="candidates && candidates.length === 0">{{ t('purchasing.merge.none') }}</EmptyState>
        <RadioGroupRoot v-else-if="candidates" :model-value="chosen" @update:model-value="chosen = textOr($event, chosen)" class="merge-supplier-order-form__orders" :aria-label="t('purchasing.merge.choose')">
            <RadioCard v-for="other in candidates" :key="other.id" :value="other.id" class="merge-supplier-order-form__order">
                <span class="merge-supplier-order-form__summary">
                    <span class="merge-supplier-order-form__reference">{{ other.reference }}</span>
                    <span class="merge-supplier-order-form__meta">{{ formatDate(other.orderedOn) }}, {{ t('purchasing.merge.units', other.orderedUnits) }}</span>
                </span>
                <MoneyAmount class="merge-supplier-order-form__total" :cents="other.total" :currency="other.currency" />
            </RadioCard>
        </RadioGroupRoot>
        <FormActions sticky>
            <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
            <BaseButton type="submit" :loading="saving" :disabled="!candidates || !chosen">{{ t('purchasing.merge.submit') }}</BaseButton>
        </FormActions>
    </form>
</template>

<style scoped>
.merge-supplier-order-form { display: flex; flex-direction: column; gap: var(--space-4); }
.merge-supplier-order-form__intro { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.merge-supplier-order-form__orders { display: flex; flex-direction: column; gap: var(--space-2); max-height: 40vh; overflow-y: auto; }

.merge-supplier-order-form__order { align-items: center; }

.merge-supplier-order-form__summary { display: flex; flex: 1; flex-direction: column; min-width: 0; }
.merge-supplier-order-form__reference { color: var(--color-ink); font-weight: 500; }
.merge-supplier-order-form__meta { color: var(--color-muted); font-size: var(--font-size-sm); }
.merge-supplier-order-form__total { font-weight: 600; }
</style>
