<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import { invoiceNumber, useCommissionDocuments } from '../../../composables/useCommissionDocuments.ts';

defineProps<{ commissionId: string; number: number }>();

const { t } = useI18n();
const { invoiceUrl } = useCommissionDocuments();
</script>

<template>
    <BaseButton variant="secondary" :href="invoiceUrl(commissionId, number)" :aria-label="t('commissions.documents.issued.download', { number: invoiceNumber(number) })" download data-turbo="false">{{ t('commissions.documents.issued.downloadShort') }}</BaseButton>
</template>
