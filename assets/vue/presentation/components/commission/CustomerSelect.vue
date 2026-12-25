<script setup lang="ts">
import { computed, ref } from 'vue';
import { ToggleGroupItem } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import ChoiceGroup from '../ui/ChoiceGroup.vue';
import CreatableSelect from '../ui/CreatableSelect.vue';
import type { Customer, CustomerKind, CustomerPayload } from '../../../domain/customer.ts';

const { t } = useI18n();

const props = defineProps<{ customers: Customer[]; save: (payload: CustomerPayload) => Promise<{ id: string }> }>();
const model = defineModel<string>({ default: '' });

const kinds: CustomerKind[] = ['private', 'business'];
const kind = ref<CustomerKind>('private');
const options = computed(() => props.customers.map((customer) => ({ value: customer.id, label: customer.name })));

const create = (name: string) => props.save({
    kind: kind.value,
    name,
    contact: { email: null, phone: null },
    address: { street: null, postcode: null, city: null, country: null },
    business: { contactName: null, siret: null, vatNumber: null },
});
</script>

<template>
    <CreatableSelect
        v-model="model"
        :options="options"
        :create="create"
        :label="t('commissions.form.customer')"
        :placeholder="t('commissions.form.customerPlaceholder')"
        :create-label="t('commissions.form.newCustomer')"
        :name-label="t('commissions.form.customerName')"
        :name-placeholder="t(`commissions.names.${kind}`)"
    >
        <template #extra>
            <ChoiceGroup v-model="kind" class="customer-select__kinds" :aria-label="t('commissions.kind')">
                <ToggleGroupItem v-for="choice in kinds" :key="choice" :value="choice" class="chip">{{ t(`commissions.kinds.${choice}`) }}</ToggleGroupItem>
            </ChoiceGroup>
        </template>
    </CreatableSelect>
</template>

<style scoped>
.customer-select__kinds { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
