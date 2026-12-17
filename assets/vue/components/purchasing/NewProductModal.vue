<script setup>
import { reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseModal from '../ui/BaseModal.vue';
import ProductForm from '../products/ProductForm.vue';
import { useProducts } from '../../composables/useProducts.js';
import { useToast } from '../../composables/useToast.js';

const dirty = reactive({});

const props = defineProps({
    reload: { type: Function, required: true },
});
const open = defineModel('open', { type: Boolean, default: false });
const emit = defineEmits(['created']);
const { t } = useI18n();
const { create } = useProducts();
const toast = useToast();
const createdId = ref(null);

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
    <BaseModal v-model:open="open" :dirty="dirty.open" :title="t('purchasing.form.newProductTitle')">
        <ProductForm v-model:dirty="dirty.open" v-if="open" :product="null" :submit="submit" @saved="onSaved" @cancel="open = false" />
    </BaseModal>
</template>
