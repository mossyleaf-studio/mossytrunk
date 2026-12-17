<script setup>
import { computed, ref } from 'vue';
import { ToggleGroupItem } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import ChoiceGroup from '../ui/ChoiceGroup.vue';
import FieldError from '../ui/FieldError.vue';
import VariantPicker from '../products/VariantPicker.vue';
import PurchaseLineField from './PurchaseLineField.vue';
import { equally } from '../../composables/cents.ts';
import { lineLabel } from '../../composables/usePurchasing.js';
import { useProductTypes } from '../../composables/useProductTypes.js';
import { sameVariant } from '../../composables/useVariantStock.js';

const { t } = useI18n();

const props = defineProps({
    products: { type: Array, required: true },
    currency: { type: String, default: 'EUR' },
});
const emit = defineEmits(['add']);
const { activeTypes, variantsOf } = useProductTypes();

const ANY = '__any__';
const PER_UNIT = 'unit';
const FOR_ALL = 'all';
const typeId = ref('');
const typeVariants = ref([]);
const collectionId = ref(ANY);
const pricing = ref(PER_UNIT);
const quantity = ref(1);
const unitPrice = ref(null);
const error = ref(null);

const purchasable = computed(() => props.products.filter((p) => !p.archived));
const typeOptions = computed(() => activeTypes.value
    .filter((type) => purchasable.value.some((p) => p.typeId === type.id))
    .map((type) => ({ value: type.id, label: type.name })));

const wanted = (candidate) => typeVariants.value.length === 0 || typeVariants.value.some((chosen) => sameVariant(chosen, candidate));

const collectionOptions = computed(() => {
    const seen = new Map();
    purchasable.value.filter((p) => p.typeId === typeId.value && p.collectionId).forEach((p) => seen.set(p.collectionId, p.collectionName));
    return [{ value: ANY, label: t('purchasing.picker.anyCollection') }, ...[...seen].map(([value, label]) => ({ value, label }))];
});
const inCollection = (p) => collectionId.value === ANY || p.collectionId === collectionId.value;

const typeItems = computed(() => purchasable.value
    .filter((p) => p.typeId === typeId.value && inCollection(p))
    .flatMap((p) => {
        if (p.activeVariants.length === 0) {
            return typeVariants.value.length === 0 ? [{ product: p, variant: null }] : [];
        }
        return p.activeVariants.filter(wanted).map((chosen) => ({ product: p, variant: chosen }));
    }));

function chooseType(id) {
    typeId.value = id;
    typeVariants.value = [];
    collectionId.value = ANY;
    error.value = null;
}

function add() {
    if (!typeId.value) {
        error.value = t('purchasing.picker.chooseType');
        return;
    }
    if (typeItems.value.length === 0) {
        error.value = t('purchasing.picker.nothingToAdd');
        return;
    }
    const units = Math.max(1, quantity.value ?? 1);
    const count = typeItems.value.length;
    const total = unitPrice.value ?? 0;
    const shareOf = (index) => (pricing.value === FOR_ALL ? equally(total, count)[index] : total * units);
    typeItems.value.forEach((item, index) => {
        emit('add', {
            productId: item.product.id,
            variant: item.variant,
            label: lineLabel(item.product, item.variant),
            quantity: units,
            totalPrice: shareOf(index),
        });
    });
    chooseType('');
    quantity.value = 1;
    unitPrice.value = null;
}
</script>

<template>
    <PurchaseLineField size="wide" :label="t('purchasing.picker.type')">
        <BaseSelect :model-value="typeId" :options="typeOptions" :placeholder="t('purchasing.picker.chooseTypePlaceholder')" :aria-label="t('purchasing.picker.type')" @update:model-value="chooseType" />
    </PurchaseLineField>
    <PurchaseLineField v-if="typeId && collectionOptions.length > 1" size="wide" :label="t('purchasing.picker.collection')">
        <BaseSelect v-model="collectionId" :options="collectionOptions" :aria-label="t('purchasing.picker.collection')" />
    </PurchaseLineField>
    <PurchaseLineField v-if="typeId && variantsOf(typeId).length" size="wide" :label="t('purchasing.picker.onlyVariants')">
        <VariantPicker v-model="typeVariants" :options="variantsOf(typeId)" />
    </PurchaseLineField>
    <PurchaseLineField size="quantity" :label="t('purchasing.picker.quantityEach')">
        <BaseNumberField v-model="quantity" :min="1" :label="t('purchasing.picker.quantityEach')" />
    </PurchaseLineField>
    <PurchaseLineField :label="t('purchasing.picker.priceFor')">
        <ChoiceGroup v-model="pricing" class="segmented" :aria-label="t('purchasing.picker.priceFor')">
            <ToggleGroupItem :value="PER_UNIT" class="segmented__item">{{ t('purchasing.picker.perUnit') }}</ToggleGroupItem>
            <ToggleGroupItem :value="FOR_ALL" class="segmented__item">{{ t('purchasing.picker.forAll') }}</ToggleGroupItem>
        </ChoiceGroup>
    </PurchaseLineField>
    <PurchaseLineField as="label" size="price" :label="t(pricing === FOR_ALL ? 'purchasing.picker.forAll' : 'purchasing.picker.unitPrice')">
        <BaseMoneyField v-model="unitPrice" :currency="currency" />
    </PurchaseLineField>
    <BaseButton variant="secondary" class="type-lines-add__add" :disabled="!typeId" @click="add">
        {{ t('purchasing.picker.addLines', { count: typeItems.length }, typeItems.length) }}
    </BaseButton>
    <FieldError v-if="error" class="type-lines-add__error">{{ error }}</FieldError>
</template>

<style scoped>
.type-lines-add__add { margin-left: auto; }
.type-lines-add__error { flex: 1 1 100%; }
</style>
