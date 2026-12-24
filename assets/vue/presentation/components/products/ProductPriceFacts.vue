<script setup lang="ts">
import { computed } from 'vue';
import { Pencil } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import type { SalesChannel } from '../../../types/channel.ts';
import type { Product } from '../../../types/product.ts';
import { mainChannelOf, otherChannelsOf, ownPriceOn, priceOn } from '../../../composables/useChannelPrices.ts';

const props = defineProps<{ product: Product; channels: SalesChannel[]; rows: { format: string | null; suffix: string; price: number }[]; label: string }>();
const emit = defineEmits<{ edit: [channel: SalesChannel, format: string | null] }>();
const { t } = useI18n();

const mainChannel = computed(() => mainChannelOf(props.channels));
</script>

<template>
    <template v-for="row in rows" :key="row.format ?? ''">
        <div><dt>{{ label }}{{ row.suffix }}</dt><dd><MoneyAmount :cents="row.price" /></dd></div>
        <div v-for="channel in otherChannelsOf(channels)" :key="channel.id">
            <dt>{{ t('products.form.channelPrice', { channel: channel.name }) }}{{ row.suffix }}</dt>
            <dd>
                <MoneyAmount :cents="priceOn(product, channel, row.format)" />
                <span v-if="ownPriceOn(product, channel, row.format) === null" class="product-page__muted"> · {{ t('products.list.followsSellingPrice', { channel: mainChannel?.name ?? '' }) }}</span>
                <IconButton :icon="Pencil" :label="`${t('products.detail.editChannelPrice', { channel: channel.name })}${row.suffix}`" @click="emit('edit', channel, row.format)" />
            </dd>
        </div>
    </template>
</template>
