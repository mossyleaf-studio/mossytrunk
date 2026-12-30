<script setup lang="ts">
import { computed } from 'vue';
import { NumberFieldInput, NumberFieldRoot } from 'reka-ui';
import { fromCents, toCents, type Cents } from '../../../domain/cents.ts';
import { intlLocale } from '../../../i18n/locale.ts';
import { decimalEntry } from './typedDecimalPoint.ts';

const props = withDefaults(defineProps<{ placeholder?: string | undefined; currency?: string }>(), { placeholder: undefined, currency: 'EUR' });
const cents = defineModel<Cents | null>({ default: null });

const format = computed(() => ({ style: 'currency' as const, currency: props.currency }));

const euros = computed({
    get: () => (cents.value === null ? undefined : fromCents(cents.value)),
    set: (value: number | undefined) => { cents.value = typeof value === 'number' && Number.isFinite(value) ? toCents(value) : null; },
});
</script>

<template>
    <NumberFieldRoot v-bind="euros === undefined ? {} : { modelValue: euros }" @update:model-value="euros = $event" :min="0" :step="0.01" disable-wheel-change :format-options="format" :locale="intlLocale()" class="money-field">
        <NumberFieldInput as-child><input class="control money-field__input" :placeholder="placeholder" v-bind="decimalEntry"></NumberFieldInput>
    </NumberFieldRoot>
</template>

<style scoped>
.money-field { width: 100%; }
.money-field__input { font-variant-numeric: tabular-nums; }
</style>
