<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { X } from '@lucide/vue';
import { ToggleGroupItem, ToggleGroupRoot } from 'reka-ui';
import BaseCombobox from '../ui/BaseCombobox.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import IconButton from '../ui/IconButton.vue';
import ProductPicker from '../products/ProductPicker.vue';
import VariantChoice from '../products/VariantChoice.vue';

const props = defineProps({
    products: { type: Array, required: true },
    types: { type: Array, required: true },
    number: { type: String, required: true },
    alternative: { type: Boolean, default: false },
    removable: { type: Boolean, default: false },
    error: { type: String, default: undefined },
});
const target = defineModel({ type: Object, required: true });
const emit = defineEmits(['remove']);
const { t } = useI18n();

const typeOptions = computed(() => props.types.filter((type) => !type.archived || type.id === target.value.id).map((type) => ({ value: type.id, label: type.name })));
const type = computed(() => props.types.find((candidate) => candidate.id === target.value.id));
const typeVariants = computed(() => (type.value?.variants ?? [])
    .filter((variant) => variant === target.value.variant || !type.value.archivedVariants.includes(variant)));
const collections = computed(() => (target.value.kind === 'type' ? [...new Map(props.products
    .filter((product) => product.typeId === target.value.id && product.collectionId)
    .map((product) => [product.collectionId, product.collectionName])).entries()] : []));
const collectionOptions = computed(() => [
    { value: '', label: t('discounts.form.allCollections') },
    ...collections.value.map(([value, label]) => ({ value, label })),
]);

function setKind(kind) {
    if (kind && kind !== target.value.kind) {
        Object.assign(target.value, { kind, id: '', variant: '', collectionId: '' });
    }
}

function setSubject(id) {
    if (id !== target.value.id) {
        Object.assign(target.value, { id, variant: '', collectionId: '' });
    }
}
</script>

<template>
    <li :class="['target-row', { 'target-row--alternative': alternative }]">
        <span v-if="alternative" class="eyebrow target-row__or">{{ t('discounts.form.or') }}</span>
        <ToggleGroupRoot
            :model-value="target.kind"
            type="single"
            class="target-row__kinds"
            :aria-label="t('discounts.form.conditionTarget', { number })"
            @update:model-value="setKind"
        >
            <ToggleGroupItem value="type" class="chip">{{ t('discounts.form.type') }}</ToggleGroupItem>
            <ToggleGroupItem value="product" class="chip">{{ t('discounts.form.product') }}</ToggleGroupItem>
        </ToggleGroupRoot>
        <IconButton
            v-if="removable"
            class="target-row__remove"
            :icon="X"
            :label="t('discounts.form.removeTarget', { number })"
            @click="emit('remove')"
        />
        <div class="target-row__target">
            <ProductPicker
                v-if="target.kind === 'product'"
                v-model="target.id"
                v-model:variant="target.variant"
                :products="products"
                :label="t('discounts.form.conditionProduct', { number })"
                :variant-label="t('discounts.form.conditionVariant', { number })"
                :extra-variants="target.variant ? [target.variant] : []"
                :none="t('discounts.form.allVariants')"
            />
            <template v-else>
                <BaseCombobox
                    :model-value="target.id"
                    :options="typeOptions"
                    :aria-label="t('discounts.form.conditionType', { number })"
                    :placeholder="t('discounts.form.chooseType')"
                    @update:model-value="(id) => setSubject(id ?? '')"
                />
                <BaseSelect
                    v-if="collections.length"
                    v-model="target.collectionId"
                    :options="collectionOptions"
                    :aria-label="t('discounts.form.conditionCollection', { number })"
                />
                <VariantChoice
                    v-if="typeVariants.length"
                    v-model="target.variant"
                    :options="typeVariants"
                    :none="t('discounts.form.allVariants')"
                    :aria-label="t('discounts.form.conditionVariant', { number })"
                />
            </template>
        </div>
        <span v-if="error" class="target-row__error" role="alert">{{ error }}</span>
    </li>
</template>

<style scoped>
.target-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    grid-template-areas:
        "kinds remove"
        "target target";
    align-items: center;
    gap: var(--space-2);
}
.target-row--alternative {
    grid-template-areas:
        "or or"
        "kinds remove"
        "target target";
}
.target-row__or { grid-area: or; }
.target-row__kinds { grid-area: kinds; display: flex; flex-wrap: wrap; gap: var(--space-1); }
.target-row :deep(.target-row__remove) { grid-area: remove; }
.target-row__target { grid-area: target; display: flex; flex-wrap: wrap; gap: var(--space-2); }
.target-row__target > * { flex: 1 1 12rem; min-width: 0; }
.target-row__target > :first-child { flex-basis: 100%; }
.target-row__error { grid-column: 1 / -1; margin: 0; color: var(--color-danger); font-size: var(--font-size-md); }
</style>
