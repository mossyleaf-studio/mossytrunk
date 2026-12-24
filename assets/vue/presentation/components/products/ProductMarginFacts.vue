<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { formatRatio } from '../../../composables/useMoney.ts';

defineProps<{ rows: { format: string | null; suffix: string; price: number; margin: number | null }[] }>();
const { t } = useI18n();
</script>

<template>
    <div v-for="row in rows" :key="row.format ?? ''">
        <dt>{{ t('products.detail.margin') }}{{ row.suffix }}</dt>
        <dd v-if="row.margin !== null"><MoneyAmount :cents="row.margin" /> <span class="product-page__muted">{{ formatRatio(row.margin, row.price) }}</span></dd>
        <dd v-else class="product-page__muted">—</dd>
    </div>
</template>
