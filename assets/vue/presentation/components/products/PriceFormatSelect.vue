<script setup lang="ts">
import { computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseSelect from '../ui/BaseSelect.vue';
import FormField from '../ui/FormField.vue';
import type { ProductChoice } from '../../../domain/product.ts';
import { NO_FORMAT, priceFormatsOf } from '../../../domain/useChannelPrices.ts';

const props = defineProps<{ products: ProductChoice[]; error?: string | undefined }>();
const format = defineModel<string>({ required: true });
const { t } = useI18n();

const formats = computed(() => priceFormatsOf(props.products));
const options = computed(() => formats.value.map((name) => ({ value: name, label: name === NO_FORMAT ? t('products.batch.withoutFormat') : name })));

watch(formats, (known) => {
    if (!known.includes(format.value)) format.value = known[0] ?? NO_FORMAT;
}, { immediate: true });
</script>

<template>
    <FormField v-if="formats.some((name) => name !== NO_FORMAT)" as="group" :label="t('products.batch.priceFormat')" :error="error">
        <BaseSelect v-model="format" :options="options" :aria-label="t('products.batch.priceFormat')" class="control--medium" />
    </FormField>
</template>
