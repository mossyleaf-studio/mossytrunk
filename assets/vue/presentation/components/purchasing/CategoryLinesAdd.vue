<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import FieldError from '../ui/FieldError.vue';
import VariantPicker from '../products/VariantPicker.vue';
import PurchaseLineField from './PurchaseLineField.vue';
import { lineLabel } from '../../../domain/supplierOrderLines.ts';
import { variantsOf } from '../../../domain/category.ts';
import { activeOf } from '../../../domain/product.ts';
import { sameVariant } from '../../../domain/variantLabel.ts';
import type { Category, ProductChoice } from '../../../domain/product.ts';
import type { AddedLine } from '../../../domain/supplierOrderGroups.ts';

const { t } = useI18n();

const props = defineProps<{
    products: ProductChoice[];
    categories: Category[];
}>();
const emit = defineEmits<{ add: [added: { lines: AddedLine[]; grouped: boolean }] }>();

const ANY = '__any__';
const categoryId = ref('');
const categoryVariants = ref<string[]>([]);
const collectionId = ref(ANY);
const quantity = ref<number | undefined>(1);
const error = ref<string | null>(null);

const purchasable = computed(() => props.products.filter((p) => !p.archived));
const categoryOptions = computed(() => activeOf(props.categories)
    .filter((category) => purchasable.value.some((p) => p.categoryId === category.id))
    .map((category) => ({ value: category.id, label: category.name })));

const wanted = (candidate: string) => categoryVariants.value.length === 0 || categoryVariants.value.some((chosen) => sameVariant(chosen, candidate));

const collectionOptions = computed(() => {
    const seen = new Map<string, string>();
    purchasable.value.filter((p) => p.categoryId === categoryId.value && p.collectionId).forEach((p) => seen.set(p.collectionId ?? '', p.collectionName ?? ''));
    return [{ value: ANY, label: t('purchasing.picker.anyCollection') }, ...[...seen].map(([value, label]) => ({ value, label }))];
});
const inCollection = (p: ProductChoice) => collectionId.value === ANY || p.collectionId === collectionId.value;

const categoryItems = computed(() => purchasable.value
    .filter((p) => p.categoryId === categoryId.value && inCollection(p))
    .flatMap((p): { product: ProductChoice; variant: string | null }[] => {
        if (p.activeVariants.length === 0) {
            return categoryVariants.value.length === 0 ? [{ product: p, variant: null }] : [];
        }
        return p.activeVariants.filter(wanted).map((chosen) => ({ product: p, variant: chosen }));
    }));

function chooseCategory(id: string) {
    categoryId.value = id;
    categoryVariants.value = [];
    collectionId.value = ANY;
    error.value = null;
}

function add() {
    if (!categoryId.value) {
        error.value = t('purchasing.picker.chooseCategory');
        return;
    }
    if (categoryItems.value.length === 0) {
        error.value = t('purchasing.picker.nothingToAdd');
        return;
    }
    const units = Math.max(1, quantity.value ?? 1);
    emit('add', {
        lines: categoryItems.value.map((item) => ({
            productId: item.product.id,
            variant: item.variant,
            label: lineLabel(item.product, item.variant),
            quantity: units,
        })),
        grouped: true,
    });
    chooseCategory('');
    quantity.value = 1;
}
</script>

<template>
    <PurchaseLineField size="wide" :label="t('purchasing.picker.category')">
        <BaseSelect :model-value="categoryId" :options="categoryOptions" :placeholder="t('purchasing.picker.chooseCategoryPlaceholder')" :aria-label="t('purchasing.picker.category')" @update:model-value="chooseCategory" />
    </PurchaseLineField>
    <PurchaseLineField v-if="categoryId && collectionOptions.length > 1" size="wide" :label="t('purchasing.picker.collection')">
        <BaseSelect v-model="collectionId" :options="collectionOptions" :aria-label="t('purchasing.picker.collection')" />
    </PurchaseLineField>
    <PurchaseLineField v-if="categoryId && variantsOf(categories, categoryId).length" size="wide" :label="t('purchasing.picker.onlyVariants')">
        <VariantPicker v-model="categoryVariants" :options="variantsOf(categories, categoryId)" />
    </PurchaseLineField>
    <PurchaseLineField size="quantity" :label="t('purchasing.picker.quantityEach')">
        <BaseNumberField v-model="quantity" :min="1" :label="t('purchasing.picker.quantityEach')" />
    </PurchaseLineField>
    <BaseButton variant="secondary" class="category-lines-add__add" :disabled="!categoryId" @click="add">
        {{ t('purchasing.picker.addLines', { count: categoryItems.length }, categoryItems.length) }}
    </BaseButton>
    <FieldError v-if="error" class="category-lines-add__error">{{ error }}</FieldError>
</template>

<style scoped>
.category-lines-add__add { margin-left: auto; }
.category-lines-add__error { flex: 1 1 100%; }
</style>
