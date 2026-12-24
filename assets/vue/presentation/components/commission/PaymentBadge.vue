<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import StatusBadge from '../ui/StatusBadge.vue';

const { t } = useI18n();

defineProps<{ paid: boolean }>();
</script>

<template>
    <StatusBadge :tone="paid ? 'success' : 'warning'">{{ t(paid ? 'commissions.status.paid' : 'commissions.status.unpaid') }}</StatusBadge>
</template>
