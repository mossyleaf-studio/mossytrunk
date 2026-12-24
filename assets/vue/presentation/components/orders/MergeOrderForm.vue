<script setup>
import { computed, onMounted, ref } from 'vue';
import { RadioGroupRoot } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import EmptyState from '../ui/EmptyState.vue';
import FormActions from '../ui/FormActions.vue';
import FormError from '../ui/FormError.vue';
import LoadFailure from '../ui/LoadFailure.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import RadioCard from '../ui/RadioCard.vue';
import PaymentMethod from './PaymentMethod.vue';
import { formatDateTime } from '../../../composables/useDate.ts';
import { useFormSubmit } from '../../../composables/useFormSubmit.ts';
import { useFormDirty } from '../../../composables/useFormDirty.ts';

const props = defineProps({
    order: { type: Object, required: true },
    candidates: { type: Function, required: true },
    submit: { type: Function, required: true },
});
const emit = defineEmits(['merged', 'cancel']);
const { t } = useI18n();

const orders = ref(null);
const loadError = ref(null);
const chosen = ref('');
const { saving, errors, run } = useFormSubmit('form', { byField: false });

const distance = (other) => Math.abs(new Date(other.placedAt) - new Date(props.order.placedAt));
const sorted = computed(() => [...(orders.value ?? [])].sort((a, b) => distance(a) - distance(b)));

async function loadCandidates() {
    try {
        const found = await props.candidates();
        orders.value = found;
        loadError.value = null;
    } catch (error) {
        loadError.value = error;
        return;
    }
    chosen.value = sorted.value[0]?.id ?? '';
    settle();
}

onMounted(loadCandidates);

async function onSubmit() {
    await run(async () => {
        await props.submit(chosen.value);
        emit('merged', orders.value.find((other) => other.id === chosen.value));
    });
}

const dirty = defineModel('dirty', { type: Boolean, default: false });
const { settle } = useFormDirty(dirty, () => chosen.value);
</script>

<template>
    <form class="merge-order-form" novalidate @submit.prevent="onSubmit">
        <p class="merge-order-form__intro">{{ t('orders.merge.intro', { reference: order.reference }) }}</p>
        <FormError v-if="errors.form">{{ errors.form }}</FormError>
        <LoadFailure v-if="loadError" :error="loadError" @retry="loadCandidates" />
        <EmptyState v-if="orders && orders.length === 0">{{ t('orders.merge.none') }}</EmptyState>
        <RadioGroupRoot v-else-if="orders" v-model="chosen" class="merge-order-form__orders" :aria-label="t('orders.merge.choose')">
            <RadioCard v-for="other in sorted" :key="other.id" :value="other.id" class="merge-order-form__order">
                <span class="merge-order-form__summary">
                    <span class="merge-order-form__when">{{ formatDateTime(other.placedAt) }}</span>
                    <span class="merge-order-form__meta">
                        {{ t('orders.merge.items', other.itemCount) }}<template v-if="other.paymentMethod"> · <PaymentMethod :method="other.paymentMethod" /></template>
                        <template v-if="other.externalReferences.length"> · {{ other.externalReferences.join(', ') }}</template>
                    </span>
                </span>
                <MoneyAmount class="merge-order-form__total" :cents="other.total" />
            </RadioCard>
        </RadioGroupRoot>
        <FormActions sticky>
            <BaseButton variant="ghost" @click="emit('cancel')">{{ t('common.cancel') }}</BaseButton>
            <BaseButton type="submit" :loading="saving" :disabled="!orders || !chosen">{{ t('orders.merge.submit') }}</BaseButton>
        </FormActions>
    </form>
</template>

<style scoped>
.merge-order-form { display: flex; flex-direction: column; gap: var(--space-4); }
.merge-order-form__intro { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.merge-order-form__orders { display: flex; flex-direction: column; gap: var(--space-2); max-height: 40vh; overflow-y: auto; }

.merge-order-form__order { align-items: center; }

.merge-order-form__summary { display: flex; flex: 1; flex-direction: column; min-width: 0; }
.merge-order-form__when { color: var(--color-ink); font-weight: 500; }
.merge-order-form__meta { color: var(--color-muted); font-size: var(--font-size-sm); }
.merge-order-form__total { font-weight: 600; }
</style>
