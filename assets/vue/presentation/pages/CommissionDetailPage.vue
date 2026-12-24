<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BackLink from '../components/ui/BackLink.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import ConfirmButton from '../components/ui/ConfirmButton.vue';
import DataTable from '../components/ui/DataTable.vue';
import BaseModal from '../components/ui/BaseModal.vue';
import MoneyAmount from '../components/ui/MoneyAmount.vue';
import CommissionDocuments from '../components/commission/CommissionDocuments.vue';
import CommissionForm from '../components/commission/CommissionForm.vue';
import CommissionWorkCard from '../components/planning/CommissionWorkCard.vue';
import PaymentBadge from '../components/commission/PaymentBadge.vue';
import PaymentForm from '../components/commission/PaymentForm.vue';
import { firstError } from '../../composables/loadErrors.ts';
import { useCommissions } from '../../composables/useCommissions.ts';
import { useCustomers } from '../../composables/useCustomers.ts';
import { formatDate } from '../../composables/useDate.ts';
import { useMutation } from '../../composables/useMutation.ts';
import { leaveAfterSave } from '../../composables/useNavigation.ts';
import { listUrl } from '../../composables/useQueryState.ts';
import { useSaved } from '../../composables/useSaved.ts';
import type { Commission, CommissionPayload } from '../../domain/commission.ts';
import type { CustomerPayload } from '../../domain/customer.ts';

const { t } = useI18n();

const props = defineProps<{ commissionId: string }>();

const { loadOne, update, remove, pay, unpay } = useCommissions();
const { customers, loadError: customersError, load: loadCustomers, save: saveCustomer } = useCustomers();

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

async function addCustomer(payload: CustomerPayload) {
    const customer = await saveCustomer(undefined, payload);
    await loadCustomers();
    return customer;
}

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
                <dl class="commission-page__facts">
                    <div><dt>{{ t('commissions.detail.customer') }}</dt><dd>{{ commission.customer.name }}</dd></div>
                    <div><dt>{{ t('commissions.detail.date') }}</dt><dd>{{ formatDate(commission.date) }}</dd></div>
                    <div v-if="commission.paidOn"><dt>{{ t('commissions.detail.paidOn') }}</dt><dd>{{ formatDate(commission.paidOn) }}</dd></div>
                    <div v-if="commission.note" class="commission-page__note"><dt>{{ t('commissions.detail.note') }}</dt><dd>{{ commission.note }}</dd></div>
                </dl>
            </BaseCard>

            <BaseCard>
                <DataTable fit :items="commission.lines">
                    <template #head>
                        <tr>
                            <th>{{ t('commissions.lines.name') }}</th>
                            <th class="data-table__cell--number">{{ t('commissions.lines.quantity') }}</th>
                            <th class="data-table__cell--number">{{ t('commissions.lines.unitPrice') }}</th>
                            <th class="data-table__cell--number">{{ t('commissions.lines.total') }}</th>
                        </tr>
                    </template>
                    <template #default="{ rows }">
                        <tr v-for="(line, index) in rows" :key="index">
                            <td class="commission-page__line"><span class="commission-page__name">{{ line.name }}</span><span v-if="line.details" class="commission-page__details">{{ line.details }}</span></td>
                            <td class="data-table__cell--number">{{ line.quantity }}</td>
                            <td class="data-table__cell--number"><MoneyAmount :cents="line.unitPrice" /></td>
                            <td class="data-table__cell--number"><MoneyAmount :cents="line.total" /></td>
                        </tr>
                    </template>
                    <template #foot>
                        <tr>
                            <td colspan="3">{{ t('commissions.lines.total') }}</td>
                            <td class="data-table__cell--number"><MoneyAmount :cents="commission.total" /></td>
                        </tr>
                    </template>
                                </DataTable>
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
.commission-page__facts { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: 0; }
.commission-page__facts dt { color: var(--color-muted); font-size: var(--font-size-sm); }
.commission-page__facts dd { margin: 0; font-weight: 600; overflow-wrap: anywhere; }
.commission-page__note { flex-basis: 100%; white-space: pre-line; }
td.commission-page__line { padding-block: var(--space-2); }
.commission-page__details { display: block; color: var(--color-muted); font-size: var(--font-size-sm); overflow-wrap: anywhere; white-space: pre-line; }
.commission-page__name { display: block; min-width: 8rem; overflow-wrap: anywhere; }
</style>
