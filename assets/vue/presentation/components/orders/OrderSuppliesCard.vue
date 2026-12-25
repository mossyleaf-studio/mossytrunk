<script setup lang="ts">
import { computed, ref } from 'vue';
import { Plus } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import BaseModal from '../ui/BaseModal.vue';
import OrderSupplies from './OrderSupplies.vue';
import SupplyForm from './SupplyForm.vue';
import { formatCents } from '../../../i18n/useMoney.ts';
import type { SalesChannel } from '../../../domain/channel.ts';
import type { Order, OrderSupply } from '../../../domain/order.ts';
import type { SuppliesPayload } from '../../../domain/orderPayload.ts';
import { suppliesOf } from '../../../domain/supplies.ts';
import { useMutation, useMutationBusy } from '../../../application/useMutation.ts';
import { useOrderSupplyWrites } from '../../../application/useOrderWrites.ts';
import { useSaved } from '../../../application/useSaved.ts';

const props = defineProps<{ order: Order; channels: SalesChannel[]; reload: () => Promise<unknown> }>();

const { t } = useI18n();
const { addSupplies, removeSupply } = useOrderSupplyWrites();
const { run } = useMutation({ busy: useMutationBusy(), reload: () => props.reload() });
const done = useSaved({ reload: () => props.reload() });
const supplyOpen = ref(false);
const channelSupplies = computed(() => suppliesOf(props.channels, props.order.channelId));

const submitSupplies = (payload: SuppliesPayload) => addSupplies([props.order.id], payload);
const onSupplyRemoved = ({ id, label }: OrderSupply) => run(() => removeSupply(props.order.id, id), t('orders.supplies.removed', { label }));

async function onSupplyAdded() {
    supplyOpen.value = false;
    await done(t('orders.supplies.added'));
}
</script>

<template>
    <BaseCard :title="t('orders.supplies.title')">
        <template #actions>
            <span v-if="order.suppliesCost > 0" class="order-supplies-card__meta">{{ t('orders.supplies.cost', { amount: formatCents(order.suppliesCost) }) }}</span>
            <BaseButton v-if="!order.refundedAt && channelSupplies.length" variant="ghost" :aria-label="t('orders.supplies.add')" @click="supplyOpen = true"><Plus size="1rem" aria-hidden="true" /> {{ t('orders.supplies.addShort') }}</BaseButton>
        </template>
        <OrderSupplies :supplies="order.supplies" :removable="!order.refundedAt" @remove="onSupplyRemoved" />
        <p v-if="!order.channelId" class="order-supplies-card__hint">{{ t('orders.supplies.noChannel') }}</p>
        <p v-else-if="!channelSupplies.length" class="order-supplies-card__hint">
            <a :href="`/channels/${order.channelId}`">{{ t('orders.supplies.noneOnChannel', { channel: order.channelName }) }}</a>
        </p>
    </BaseCard>
    <BaseModal v-model:open="supplyOpen" size="md" :context="order.reference" :title="t('orders.supplies.add')">
        <SupplyForm v-if="supplyOpen" :supplies="channelSupplies" :submit="submitSupplies" @saved="onSupplyAdded" @cancel="supplyOpen = false" />
    </BaseModal>
</template>

<style scoped>
.order-supplies-card__hint { margin: var(--space-2) 0 0; color: var(--color-muted); font-size: var(--font-size-md); }
.order-supplies-card__meta { color: var(--color-muted); font-size: var(--font-size-md); }

@media (max-width: 40rem) { .order-supplies-card__meta { display: none; } }
</style>
