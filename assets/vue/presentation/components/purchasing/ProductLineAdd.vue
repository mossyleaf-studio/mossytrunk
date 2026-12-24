<script setup>
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import ProductPicker from '../products/ProductPicker.vue';
import PurchaseLineField from './PurchaseLineField.vue';
import { lineLabel } from '../../../composables/supplierOrderLines.ts';

const { t } = useI18n();

const props = defineProps({
    products: { type: Array, required: true },
});
const productId = defineModel({ type: String, default: '' });
const emit = defineEmits(['add']);

const picker = ref(null);
const variant = ref('');
const quantity = ref(1);

function add() {
    if (!picker.value.validate()) {
        return;
    }
    const chosen = variant.value || null;
    emit('add', {
        lines: [{
            productId: productId.value,
            variant: chosen,
            label: lineLabel(props.products.find((p) => p.id === productId.value), chosen),
            quantity: Math.max(1, quantity.value ?? 1),
        }],
        grouped: false,
    });
    productId.value = '';
    quantity.value = 1;
}
</script>

<template>
    <PurchaseLineField size="wide" :label="t('products.picker.product')">
        <ProductPicker ref="picker" v-model="productId" v-model:variant="variant" :products="products" />
    </PurchaseLineField>
    <PurchaseLineField size="quantity" :label="t('purchasing.picker.quantity')">
        <BaseNumberField v-model="quantity" :min="1" :label="t('purchasing.picker.orderedQuantity')" />
    </PurchaseLineField>
    <BaseButton variant="secondary" class="product-line-add__add" @click="add">{{ t('common.add') }}</BaseButton>
</template>

<style scoped>
.product-line-add__add { margin-left: auto; }
</style>
