<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Plus } from '@lucide/vue';
import { ToggleGroupItem } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import ChoiceGroup from '../components/ui/ChoiceGroup.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import FormModal from '../components/ui/FormModal.vue';
import ListToolbar from '../components/ui/ListToolbar.vue';
import CommissionForm from '../components/commission/CommissionForm.vue';
import CommissionList from '../components/commission/CommissionList.vue';
import CustomerForm from '../components/commission/CustomerForm.vue';
import CustomerList from '../components/commission/CustomerList.vue';
import { commissionsTotal } from '../composables/commissionTotals.ts';
import { useCommissions } from '../composables/useCommissions.ts';
import { useCustomers } from '../composables/useCustomers.ts';
import { useMutation } from '../composables/useMutation.ts';
import { useSaved } from '../composables/useSaved.ts';
import { formatCents } from '../composables/useMoney.ts';
import { queryText } from '../composables/useQueryState.ts';
import type { Customer, CustomerPayload } from '../types/customer.ts';

const { t } = useI18n();
const { customers, loadError, load, save, remove } = useCustomers();
const { commissions, loadError: commissionsError, load: loadCommissions, create } = useCommissions();
const reload = () => Promise.all([load(), loadCommissions()]);
const { run } = useMutation({ reload });
const done = useSaved({ reload });

const status = queryText('status', 'all');
const unpaid = computed(() => commissions.value.filter((commission) => commission.paidOn === null));
const visible = computed(() => {
    if (status.value === 'unpaid') return unpaid.value;
    return status.value === 'paid' ? commissions.value.filter((commission) => commission.paidOn !== null) : commissions.value;
});
const filters = computed(() => [
    { value: 'all', label: t('commissions.list.all') },
    { value: 'unpaid', label: t('commissions.list.unpaid', { count: unpaid.value.length }) },
    { value: 'paid', label: t('commissions.list.paid') },
]);
const commissionOpen = ref(false);

async function addCustomer(payload: CustomerPayload) {
    const customer = await save(undefined, payload);
    await load();
    return customer;
}

async function onCommissionSaved(title: string) {
    commissionOpen.value = false;
    await done(t('commissions.detail.added', { title }));
}

const editing = ref<Customer>();
const modalOpen = ref(false);

function open(customer?: Customer) {
    editing.value = customer;
    modalOpen.value = true;
}

const submit = (payload: CustomerPayload) => save(editing.value?.id, payload);

async function onSaved(name: string) {
    modalOpen.value = false;
    await done(t(editing.value ? 'commissions.updated' : 'commissions.created', { name }));
}

async function onRemove(customer: Customer) {
    await run(() => remove(customer.id), t('commissions.removed', { name: customer.name }));
}

onMounted(reload);
</script>

<template>
    <AppLayout :title="t('commissions.title')">
        <template #actions>
            <BaseButton variant="secondary" @click="open()">{{ t('commissions.add') }}</BaseButton>
            <BaseButton @click="commissionOpen = true"><Plus size="1rem" aria-hidden="true" /> {{ t('commissions.newCommission') }}</BaseButton>
        </template>

        <div class="commissions-page">
            <BaseCard :title="t('commissions.commissions')">
                <ListToolbar v-if="commissions.length" :count="t('commissions.list.count', visible.length)" :total="formatCents(commissionsTotal(visible))">
                    <ChoiceGroup v-model="status" class="commissions-page__filters" :aria-label="t('commissions.list.filterLabel')">
                        <ToggleGroupItem v-for="filter in filters" :key="filter.value" :value="filter.value" class="chip">{{ filter.label }}</ToggleGroupItem>
                    </ChoiceGroup>
                </ListToolbar>
                <CommissionList :commissions="visible" :filtered="commissions.length > 0" :error="commissionsError ?? undefined" @retry="loadCommissions" @reset="status = 'all'" />
            </BaseCard>

            <BaseCard :title="t('commissions.customers')">
                <CustomerList v-if="customers.length || loadError" :customers="customers" :error="loadError ?? undefined" @edit="open" @remove="onRemove" @retry="load" />
                <EmptyState v-else>{{ t('commissions.empty') }}</EmptyState>
            </BaseCard>
        </div>

        <FormModal v-model:open="modalOpen" :context="editing?.name" :title="editing ? t('commissions.editTitle') : t('commissions.add')">
            <CustomerForm
                v-if="modalOpen"
                :key="editing?.id ?? 'new'"
                :customer="editing"
                :submit="submit"
                @saved="onSaved"
                @cancel="modalOpen = false"
            />
        </FormModal>
        <FormModal v-model:open="commissionOpen" :title="t('commissions.newCommission')" variant="large">
            <CommissionForm v-if="commissionOpen" :customers="customers" :save-customer="addCustomer" :submit="create" @saved="onCommissionSaved" @cancel="commissionOpen = false" />
        </FormModal>
    </AppLayout>
</template>

<style scoped>
.commissions-page { display: flex; flex-direction: column; gap: var(--space-5); }
.commissions-page__filters { display: flex; gap: var(--space-2); flex-wrap: wrap; }
</style>
