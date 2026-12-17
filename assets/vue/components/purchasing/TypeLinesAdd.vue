<script setup>
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import FieldError from '../ui/FieldError.vue';
import VariantPicker from '../products/VariantPicker.vue';
import PurchaseLineField from './PurchaseLineField.vue';
import { lineLabel } from '../../composables/usePurchasing.js';
import { useProductTypes } from '../../composables/useProductTypes.js';
import { sameVariant } from '../../composables/useVariantStock.js';

const { t } = useI18n();

const props = defineProps({
    products: { type: Array, required: true },
});
const emit = defineEmits(['add']);
const { activeTypes, variantsOf } = useProductTypes();

const ANY = '__any__';
const typeId = ref('');
const typeVariants = ref([]);
const collectionId = ref(ANY);
const quantity = ref(1);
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

const groupName = computed(() => {
    const type = activeTypes.value.find((candidate) => candidate.id === typeId.value)?.name ?? '';
    const collection = collectionId.value === ANY ? null : collectionOptions.value.find((option) => option.value === collectionId.value)?.label;
    return collection ? `${type} · ${collection}` : type;
});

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
    emit('add', {
        lines: typeItems.value.map((item) => ({
            productId: item.product.id,
            variant: item.variant,
            label: lineLabel(item.product, item.variant),
            quantity: units,
        })),
        group: groupName.value,
    });
    chooseType('');
    quantity.value = 1;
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
    <BaseButton variant="secondary" class="type-lines-add__add" :disabled="!typeId" @click="add">
        {{ t('purchasing.picker.addLines', { count: typeItems.length }, typeItems.length) }}
    </BaseButton>
    <FieldError v-if="error" class="type-lines-add__error">{{ error }}</FieldError>
</template>

<style scoped>
.type-lines-add__add { margin-left: auto; }
.type-lines-add__error { flex: 1 1 100%; }
</style>
