<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import CreatableSelect from '../ui/CreatableSelect.vue';
import type { Supplier, SupplierPayload } from '../../../domain/supplier.ts';

const props = defineProps<{
    suppliers: Supplier[];
    save: (id: string | null, payload: SupplierPayload) => Promise<Supplier>;
}>();
const supplierId = defineModel<string>({ default: '' });
const { t } = useI18n();

const options = computed(() => props.suppliers.map((supplier) => ({ value: supplier.id, label: supplier.name })));
</script>

<template>
    <CreatableSelect
        v-model="supplierId"
        :options="options"
        :create="(name) => save(null, { name })"
        :label="t('purchasing.supplierSelect.label')"
        :placeholder="t('purchasing.supplierSelect.placeholder')"
        :create-label="t('purchasing.supplierSelect.new')"
        :name-label="t('purchasing.supplierSelect.nameLabel')"
        :name-placeholder="t('purchasing.supplierSelect.namePlaceholder')"
    />
</template>
