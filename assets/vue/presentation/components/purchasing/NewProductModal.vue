<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseModal from '../ui/BaseModal.vue';
import ProductForm from '../products/ProductForm.vue';
import { useCategoryWrites } from '../../../application/useCategoryWrites.ts';
import { useProductWrites } from '../../../application/useProductWrites.ts';
import { useToast } from '../../../application/useToast.ts';
import type { Category } from '../../../domain/product.ts';
import { present } from '../../../domain/present.ts';

const props = defineProps<{
    reload: () => Promise<unknown> | unknown;
    categories: Category[];
}>();
const open = defineModel<boolean>('open', { default: false });
const emit = defineEmits<{ created: [id: string] }>();
const { t } = useI18n();
const { create } = useProductWrites();
const { create: createCategory, reload: reloadCategories } = useCategoryWrites();
const toast = useToast();
const createdId = ref<string | null>(null);
const summary = ref('');

async function submit(payload: Parameters<typeof create>[0]) {
    createdId.value = (await create(payload)).id;
}

async function onSaved(name: string) {
    open.value = false;
    toast.success(t('purchasing.form.productCreated', { name }));
    await props.reload();
    emit('created', present(createdId.value ?? undefined));
}
</script>

<template>
    <BaseModal v-model:open="open" size="lg" :context="summary" :title="t('purchasing.form.newProductTitle')">
        <ProductForm v-if="open" v-model:summary="summary" :categories="categories" :reload-categories="reloadCategories" :create-category="createCategory" :submit="submit" @saved="onSaved" @cancel="open = false" />
    </BaseModal>
</template>
