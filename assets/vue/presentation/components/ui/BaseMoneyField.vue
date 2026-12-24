<script setup lang="ts">
import { computed } from 'vue';
import { NumberFieldInput, NumberFieldRoot } from 'reka-ui';
import { fromCents, toCents } from '../../../composables/cents.ts';
import { intlLocale } from '../../../i18n/locale.js';

const props = withDefaults(defineProps<{ placeholder?: string; currency?: string }>(), { placeholder: undefined, currency: 'EUR' });
const cents = defineModel<number | null>({ default: null });

const format = computed(() => ({ style: 'currency' as const, currency: props.currency }));

const euros = computed({
    get: () => (cents.value === null ? undefined : fromCents(cents.value)),
    set: (value: number | undefined) => { cents.value = typeof value === 'number' && Number.isFinite(value) ? toCents(value) : null; },
});
</script>

<template>
    <NumberFieldRoot v-model="euros" :min="0" :step="0.01" :format-options="format" :locale="intlLocale() ?? undefined" class="money-field">
        <NumberFieldInput class="control money-field__input" :placeholder="placeholder" />
    </NumberFieldRoot>
</template>

<style scoped>
.money-field { width: 100%; }
.money-field__input { font-variant-numeric: tabular-nums; }
</style>
