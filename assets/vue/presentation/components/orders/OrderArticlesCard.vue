<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseCard from '../ui/BaseCard.vue';
import BaseModal from '../ui/BaseModal.vue';
import IdentifyLineForm from './IdentifyLineForm.vue';
import OrderLines from './OrderLines.vue';
import SplitLineForm from './SplitLineForm.vue';
import type { Order, OrderLine } from '../../../domain/order.ts';
import type { IdentifyLinePayload, SplitLinePayload } from '../../../domain/orderPayload.ts';
import { unitsOf } from '../../../domain/orderUnits.ts';
import { settleableWith } from '../../../domain/splitLine.ts';
import type { ProductChoice } from '../../../domain/product.ts';
import { useModalTarget } from '../../composables/useModalTarget.ts';
import { useMutation, useMutationBusy } from '../../../application/useMutation.ts';
import { useOrderLineWrites } from '../../../application/useOrderWrites.ts';
import { useSaved } from '../../../application/useSaved.ts';

const props = defineProps<{ order: Order; products: ProductChoice[]; reload: () => Promise<unknown> }>();

const { t } = useI18n();
const { identifyLine, markLineOutsideCatalogue, splitLine } = useOrderLineWrites();
const { run } = useMutation({ busy: useMutationBusy(), reload: () => props.reload() });
const done = useSaved({ reload: () => props.reload() });
const { target: identifying, open: identifyOpen } = useModalTarget<OrderLine>();
const { target: splitting, open: splitOpen } = useModalTarget<OrderLine>();
const unitCount = computed(() => unitsOf(props.order.lines));
const others = computed(() => (splitting.value ? settleableWith(props.order.lines, splitting.value.id) : []));

const onMarkedOutsideCatalogue = ({ id, label }: OrderLine) => run(() => markLineOutsideCatalogue(props.order.id, id), t('orders.lines.markedOutsideCatalogue', { label }));
const submitSplit = (payload: SplitLinePayload) => (splitting.value ? splitLine(props.order.id, splitting.value.id, payload) : Promise.resolve());
const submitIdentify = (payload: IdentifyLinePayload) => (identifying.value ? identifyLine(props.order.id, identifying.value.id, payload) : Promise.resolve());

async function onIdentified(name: string) {
    identifying.value = null;
    await done(t('orders.identify.saved', { name }));
}

async function onSplit() {
    splitting.value = null;
    await done(t('orders.split.saved'));
}
</script>

<template>
    <BaseCard :title="t('orders.detail.items')">
        <template #actions>
            <span class="order-articles-card__meta">{{ t('orders.detail.articleCount', order.lines.length) }} · {{ t('orders.detail.unitCount', unitCount) }}</span>
        </template>
        <OrderLines :lines="order.lines" :identifiable="!order.refundedAt" @identify="identifying = $event" @split="splitting = $event" @mark-outside-catalogue="onMarkedOutsideCatalogue" />
    </BaseCard>
    <BaseModal v-model:open="splitOpen" size="md" :context="order.reference" :title="t('orders.split.title')">
        <SplitLineForm v-if="splitting" :line="splitting" :others="others" :products="products" :submit="submitSplit" @saved="onSplit" @cancel="splitting = null" />
    </BaseModal>
    <BaseModal v-model:open="identifyOpen" size="sm" :context="order.reference" :title="t('orders.identify.title')">
        <IdentifyLineForm v-if="identifying" :line="identifying" :products="products" :submit="submitIdentify" @saved="onIdentified" @cancel="identifying = null" />
    </BaseModal>
</template>

<style scoped>
.order-articles-card__meta { color: var(--color-muted); font-size: var(--font-size-md); }

@media (max-width: 40rem) { .order-articles-card__meta { display: none; } }
</style>
