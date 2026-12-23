<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Plus } from '@lucide/vue';
import { ToggleGroupItem } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import ChoiceGroup from '../components/ui/ChoiceGroup.vue';
import FormModal from '../components/ui/FormModal.vue';
import ListToolbar from '../components/ui/ListToolbar.vue';
import CommissionForm from '../components/commission/CommissionForm.vue';
import CommissionList from '../components/commission/CommissionList.vue';
import { commissionsTotal } from '../composables/commissionTotals.ts';
import { useCommissions } from '../composables/useCommissions.ts';
import { useCustomers } from '../composables/useCustomers.ts';
import { useSaved } from '../composables/useSaved.ts';
import { formatCents } from '../composables/useMoney.ts';
import { queryText } from '../composables/useQueryState.ts';
import type { CustomerPayload } from '../types/customer.ts';

const { t } = useI18n();
const { customers, loadError, load, save } = useCustomers();
const { commissions, loadError: commissionsError, load: loadCommissions, create } = useCommissions();
const reload = () => Promise.all([load(), loadCommissions()]);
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

onMounted(reload);
</script>

<template>
    <AppLayout :title="t('commissions.title')" :failure="loadError" @retry="load">
        <template #actions>
            <BaseButton @click="commissionOpen = true"><Plus size="1rem" aria-hidden="true" /> {{ t('commissions.newCommission') }}</BaseButton>
        </template>

        <BaseCard :title="t('commissions.commissions')">
            <ListToolbar v-if="commissions.length" :count="t('commissions.list.count', visible.length)" :total="formatCents(commissionsTotal(visible))">
                <ChoiceGroup v-model="status" class="commissions-page__filters" :aria-label="t('commissions.list.filterLabel')">
                    <ToggleGroupItem v-for="filter in filters" :key="filter.value" :value="filter.value" class="chip">{{ filter.label }}</ToggleGroupItem>
                </ChoiceGroup>
            </ListToolbar>
            <CommissionList :commissions="visible" :filtered="commissions.length > 0" :error="commissionsError ?? undefined" @retry="loadCommissions" @reset="status = 'all'" />
        </BaseCard>

        <FormModal v-model:open="commissionOpen" :title="t('commissions.newCommission')" variant="large">
            <CommissionForm v-if="commissionOpen" :customers="customers" :save-customer="addCustomer" :submit="create" @saved="onCommissionSaved" @cancel="commissionOpen = false" />
        </FormModal>
    </AppLayout>
</template>

<style scoped>
.commissions-page__filters { display: flex; gap: var(--space-2); flex-wrap: wrap; }
</style>
