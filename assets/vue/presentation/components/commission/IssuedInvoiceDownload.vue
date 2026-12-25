<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import { invoiceNumber } from '../../composables/documentWording.ts';

defineProps<{ href: string; number: number }>();

const { t } = useI18n();
</script>

<template>
    <BaseButton variant="secondary" :href="href" :aria-label="t('commissions.documents.issued.download', { number: invoiceNumber(number) })" download data-turbo="false">{{ t('commissions.documents.issued.downloadShort') }}</BaseButton>
</template>
