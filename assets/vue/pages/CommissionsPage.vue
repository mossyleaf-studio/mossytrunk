<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { Plus } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import AppLayout from '../layouts/AppLayout.vue';
import BaseButton from '../components/ui/BaseButton.vue';
import BaseCard from '../components/ui/BaseCard.vue';
import EmptyState from '../components/ui/EmptyState.vue';
import FormModal from '../components/ui/FormModal.vue';
import CustomerForm from '../components/commission/CustomerForm.vue';
import CustomerList from '../components/commission/CustomerList.vue';
import { useCustomers } from '../composables/useCustomers.ts';
import { useMutation } from '../composables/useMutation.ts';
import { useSaved } from '../composables/useSaved.ts';
import type { Customer, CustomerPayload } from '../types/customer.ts';

const { t } = useI18n();
const { customers, loadError, load, save, remove } = useCustomers();
const { run } = useMutation({ reload: load });
const done = useSaved({ reload: load });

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

onMounted(load);
</script>

<template>
    <AppLayout :title="t('commissions.title')">
        <template #actions>
            <BaseButton @click="open()"><Plus size="1rem" aria-hidden="true" /> {{ t('commissions.add') }}</BaseButton>
        </template>

        <BaseCard :title="t('commissions.customers')">
            <CustomerList v-if="customers.length || loadError" :customers="customers" :error="loadError ?? undefined" @edit="open" @remove="onRemove" @retry="load" />
            <EmptyState v-else>{{ t('commissions.empty') }}</EmptyState>
        </BaseCard>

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
    </AppLayout>
</template>
