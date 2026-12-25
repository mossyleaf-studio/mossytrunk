<script setup lang="ts">
import { computed, ref } from 'vue';
import { Plus } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import BaseModal from '../ui/BaseModal.vue';
import GrantDiscountForm from './GrantDiscountForm.vue';
import OrderMargin from './OrderMargin.vue';
import OrderTotals from './OrderTotals.vue';
import PostageForm from './PostageForm.vue';
import { offeredDiscounts, type DiscountRule } from '../../../domain/discountRule.ts';
import type { Order, OrderDiscount } from '../../../domain/order.ts';
import type { GrantDiscountPayload, PostagePayload } from '../../../domain/orderPayload.ts';
import { useMutation, useMutationBusy } from '../../../application/useMutation.ts';
import { useOrderSummaryWrites } from '../../../application/useOrderWrites.ts';
import { useSaved } from '../../../application/useSaved.ts';

const props = defineProps<{ order: Order; discountRules: DiscountRule[]; reload: () => Promise<unknown> }>();

const { t } = useI18n();
const { stamp, grantDiscount, withdrawDiscount } = useOrderSummaryWrites();
const { run } = useMutation({ busy: useMutationBusy(), reload: () => props.reload() });
const done = useSaved({ reload: () => props.reload() });
const postageOpen = ref(false);
const discountOpen = ref(false);
const offered = computed(() => offeredDiscounts(props.discountRules, props.order));

const submitPostage = (payload: PostagePayload) => stamp(props.order.id, payload);
const submitDiscount = (payload: GrantDiscountPayload) => grantDiscount(props.order.id, payload);

async function onPostageSaved() {
    postageOpen.value = false;
    await done(t('orders.postage.saved'));
}

async function onDiscountGranted(name: string) {
    discountOpen.value = false;
    await done(t('orders.discounts.granted', { name }));
}

async function onDiscountWithdrawn({ ruleId, label }: OrderDiscount) {
    if (ruleId !== null) await run(() => withdrawDiscount(props.order.id, ruleId), t('orders.discounts.withdrawn', { name: label }));
}
</script>

<template>
    <BaseCard class="order-summary-card" :aria-label="t('orders.detail.summary')">
        <OrderTotals
            :subtotal="order.subtotal"
            :discounts="order.discounts"
            :shipping="order.shipping"
            :total="order.total"
            link-rules
            :withdrawable="!order.refundedAt"
            @withdraw="onDiscountWithdrawn"
        >
            <template v-if="!order.refundedAt && offered.length" #add>
                <BaseButton variant="ghost" @click="discountOpen = true"><Plus size="1rem" aria-hidden="true" /> {{ t('orders.discounts.add') }}</BaseButton>
            </template>
        </OrderTotals>
        <OrderMargin
            :cost-of-goods="order.costOfGoods"
            :supplies-cost="order.suppliesCost"
            :charges="order.charges"
            :postage="order.postage"
            :postage-editable="order.channelId !== null"
            :margin="order.margin"
            @edit-postage="postageOpen = true"
        />
    </BaseCard>
    <BaseModal v-model:open="postageOpen" size="sm" :context="order.reference" :title="t('orders.postage.title')">
        <PostageForm v-if="postageOpen" :postage="order.postage" :submit="submitPostage" @saved="onPostageSaved" @cancel="postageOpen = false" />
    </BaseModal>
    <BaseModal v-model:open="discountOpen" size="sm" :context="order.reference" :title="t('orders.discounts.add')">
        <GrantDiscountForm v-if="discountOpen" :rules="offered" :submit="submitDiscount" @saved="onDiscountGranted" @cancel="discountOpen = false" />
    </BaseModal>
</template>

<style scoped>
.order-summary-card { display: flex; flex-direction: column; gap: var(--space-4); }
</style>
