<script setup>
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseModal from '../ui/BaseModal.vue';
import ProductForm from '../products/ProductForm.vue';
import { useCategoryWrites } from '../../../application/useCategoryWrites.ts';
import { useProductWrites } from '../../../application/useProductWrites.ts';
import { useToast } from '../../../application/useToast.ts';

const props = defineProps({
    reload: { type: Function, required: true },
    categories: { type: Array, required: true },
});
const open = defineModel('open', { type: Boolean, default: false });
const emit = defineEmits(['created']);
const { t } = useI18n();
const { create } = useProductWrites();
const { create: createCategory, reload: reloadCategories } = useCategoryWrites();
const toast = useToast();
const createdId = ref(null);
const summary = ref('');

async function submit(payload) {
    createdId.value = (await create(payload)).id;
}

async function onSaved(name) {
    open.value = false;
    toast.success(t('purchasing.form.productCreated', { name }));
    await props.reload();
    emit('created', createdId.value);
}
</script>

<template>
    <BaseModal v-model:open="open" size="lg" :context="summary" :title="t('purchasing.form.newProductTitle')">
        <ProductForm v-if="open" v-model:summary="summary" :product="null" :categories="categories" :reload-categories="reloadCategories" :create-category="createCategory" :submit="submit" @saved="onSaved" @cancel="open = false" />
    </BaseModal>
</template>
