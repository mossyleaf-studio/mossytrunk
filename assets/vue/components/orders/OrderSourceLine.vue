<script setup>
import { useI18n } from 'vue-i18n';

defineProps({
    order: { type: Object, required: true },
});

const { t } = useI18n();
</script>

<template>
    <a v-if="order.event" :href="`/events/${order.event.id}`">{{ order.event.name }}</a>
    <template v-else-if="order.source !== 'manual'">{{ t('orders.shop', { source: order.sourceLabel }) }}</template>
    <template v-else>{{ order.channelName ? t('orders.detail.channel', { channel: order.channelName }) : t('orders.outsideEvents') }}</template>
    <template v-if="order.channelName && (order.event || order.source !== 'manual')"> · {{ t('orders.detail.channel', { channel: order.channelName }) }}</template>
    <span v-if="order.source !== 'manual'"> · {{ t('orders.detail.importedFrom', { source: order.sourceLabel }) }}</span>
</template>
