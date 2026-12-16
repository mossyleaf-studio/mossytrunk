<script setup>
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import ProductPicker from '../products/ProductPicker.vue';
import PurchaseLineField from './PurchaseLineField.vue';
import { lineLabel } from '../../composables/usePurchasing.js';

const { t } = useI18n();

const props = defineProps({
    products: { type: Array, required: true },
    currency: { type: String, default: 'EUR' },
});
const productId = defineModel({ type: String, default: '' });
const emit = defineEmits(['add']);

const picker = ref(null);
const variant = ref('');
const quantity = ref(1);
const totalPrice = ref(null);

function add() {
    if (!picker.value.validate()) {
        return;
    }
    const chosen = variant.value || null;
    emit('add', {
        productId: productId.value,
        variant: chosen,
        label: lineLabel(props.products.find((p) => p.id === productId.value), chosen),
        quantity: Math.max(1, quantity.value ?? 1),
        totalPrice: totalPrice.value ?? 0,
    });
    productId.value = '';
    quantity.value = 1;
    totalPrice.value = null;
}
</script>

<template>
    <PurchaseLineField size="wide" :label="t('products.picker.product')">
        <ProductPicker ref="picker" v-model="productId" v-model:variant="variant" :products="products" />
    </PurchaseLineField>
    <PurchaseLineField size="quantity" :label="t('purchasing.picker.quantity')">
        <BaseNumberField v-model="quantity" :min="1" :label="t('purchasing.picker.orderedQuantity')" />
    </PurchaseLineField>
    <PurchaseLineField as="label" size="price" :label="t('purchasing.picker.totalPrice')">
        <BaseMoneyField v-model="totalPrice" :currency="currency" />
    </PurchaseLineField>
    <BaseButton variant="secondary" class="product-line-add__add" @click="add">{{ t('common.add') }}</BaseButton>
</template>

<style scoped>
.product-line-add__add { margin-left: auto; }
</style>
