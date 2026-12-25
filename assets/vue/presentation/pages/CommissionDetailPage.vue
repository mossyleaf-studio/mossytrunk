<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BackLink from '../components/ui/BackLink.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import ConfirmButton from '../components/ui/ConfirmButton.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import CommissionDocuments from '../components/commission/CommissionDocuments.vue';
import CommissionFacts from '../components/commission/CommissionFacts.vue';
import CommissionForm from '../components/commission/CommissionForm.vue';
import CommissionLineTable from '../components/commission/CommissionLineTable.vue';
import CommissionWorkCard from '../components/planning/CommissionWorkCard.vue';
import PaymentBadge from '../components/commission/PaymentBadge.vue';
import PaymentForm from '../components/commission/PaymentForm.vue';
import { firstError } from '../../application/loadErrors.ts';
import { useCommissions } from '../../application/useCommissions.ts';
import { useCustomers } from '../../application/useCustomers.ts';
import { useMutation } from '../../application/useMutation.ts';
import { leaveAfterSave } from '../../application/useNavigation.ts';
import { listUrl } from '../../application/useQueryState.ts';
import { useSaved } from '../../application/useSaved.ts';
import type { Commission, CommissionPayload } from '../../domain/commission.ts';

const { t } = useI18n();

const props = defineProps<{ commissionId: string }>();

const { loadOne, update, remove, pay, unpay } = useCommissions();
const { customers, loadError: customersError, load: loadCustomers, createAndReload: addCustomer } = useCustomers();

const commission = ref<Commission | null>(null);
const commissionError = ref<Error | null>(null);
const failure = firstError(commissionError, customersError);
const editOpen = ref(false);
const paymentOpen = ref(false);
const paid = computed(() => commission.value !== null && commission.value.paidOn !== null);
const title = computed(() => commission.value?.title);

const load = () => loadOne(props.commissionId, commission, commissionError);
const reload = () => Promise.all([load(), loadCustomers()]);
const { run } = useMutation();
const done = useSaved({ reload: load });

const submit = (payload: CommissionPayload) => update(props.commissionId, payload);
const submitPayment = (paidOn: string) => pay(props.commissionId, paidOn);

async function onSaved(saved: string) {
    editOpen.value = false;
    await done(t('commissions.detail.updated', { title: saved }));
}

async function onPaid() {
    paymentOpen.value = false;
    await done(t('commissions.payment.marked', { title: title.value }));
}

async function onUndo() {
    if (await run(() => unpay(props.commissionId), t('commissions.payment.undone', { title: title.value }))) await load();
}

async function onRemove() {
    if (await run(() => remove(props.commissionId), t('commissions.detail.deleted', { title: title.value }))) leaveAfterSave(listUrl('/commissions'));
}

onMounted(reload);
</script>

<template>
    <AppLayout :title="title ?? t('commissions.detail.title')" :failure="failure" @retry="reload">
        <template #back><BackLink :href="listUrl('/commissions')">{{ t('commissions.detail.back') }}</BackLink></template>
        <template #actions>
            <template v-if="commission">
                <ConfirmButton
                    v-if="!paid && commission.invoices.length === 0"
                    destructive
                    variant="delete"
                    :label="t('common.delete')"
                    :title="t('commissions.detail.deleteTitle', { title: commission.title })"
                    :confirm-label="t('commissions.detail.deleteConfirm')"
                    :message="t('commissions.detail.deleteMessage')"
                    @confirm="onRemove"
                />
                <ConfirmButton
                    v-if="paid"
                    variant="secondary"
                    :label="t('commissions.payment.undo')"
                    :message="t('commissions.payment.undoMessage')"
                    :cancel-label="t('commissions.payment.keep')"
                    @confirm="onUndo"
                />
                <BaseButton variant="secondary" @click="editOpen = true">{{ t('common.edit') }}</BaseButton>
                <BaseButton v-if="!paid" @click="paymentOpen = true">{{ t('commissions.payment.mark') }}</BaseButton>
            </template>
        </template>

        <template v-if="commission" #badge>
            <PaymentBadge :paid="paid" />
        </template>

        <div v-if="commission" class="commission-page">
            <BaseCard>
                <CommissionFacts :commission="commission" />
            </BaseCard>

            <BaseCard>
                <CommissionLineTable :lines="commission.lines" :total="commission.total" />
            </BaseCard>

            <CommissionWorkCard :commission-id="commission.id" :title="commission.title" />

            <CommissionDocuments :commission-id="commission.id" :documents="commission.documents" :invoices="commission.invoices" :quote="commission.quote" :paid="paid" :reload="load" />
        </div>

        <BaseModal v-model:open="editOpen" :context="commission?.title" :title="t('commissions.form.editTitle')" variant="large">
            <CommissionForm
                v-if="commission"
                :commission="commission"
                :customers="customers"
                :save-customer="addCustomer"
                :submit="submit"
                @saved="onSaved"
                @cancel="editOpen = false"
            />
        </BaseModal>
        <BaseModal v-model:open="paymentOpen" size="sm" :context="commission?.title" :title="t('commissions.payment.mark')">
            <PaymentForm v-if="paymentOpen" :submit="submitPayment" @saved="onPaid" @cancel="paymentOpen = false" />
        </BaseModal>
    </AppLayout>
</template>

<style scoped>
.commission-page { display: flex; flex-direction: column; gap: var(--space-5); }
</style>
