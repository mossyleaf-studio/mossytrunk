<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { Trash2 } from '@lucide/vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import IconButton from '../ui/IconButton.vue';
import TargetSearch from './TargetSearch.vue';

const props = defineProps({
    products: { type: Array, required: true },
    categories: { type: Array, required: true },
    index: { type: Number, required: true },
    errors: { type: Object, required: true },
    error: { type: String, default: undefined },
    removable: { type: Boolean, default: false },
});
const condition = defineModel({ type: Object, required: true });
const emit = defineEmits(['remove']);
const { t } = useI18n();

const targetError = (position) => ['id', 'variant', 'collectionId'].map((field) => props.errors[`conditions[${props.index}].targets[${position}].${field}`]).find(Boolean);
const targetErrors = computed(() => condition.value.targets.map((_, position) => targetError(position)));
const targetMessage = computed(() => targetErrors.value.find(Boolean));
</script>

<template>
    <div :class="['condition-editor', { 'condition-editor--invalid': error || targetMessage }]" role="group" :aria-label="t('discounts.form.condition', { number: index + 1 })" :data-test="`condition-${index}`">
        <div class="condition-editor__sentence">
            <span>{{ t('discounts.form.atLeast') }}</span>
            <BaseNumberField v-model="condition.quantity" class="condition-editor__quantity" :min="1" :label="t('discounts.form.conditionQuantity', { number: index + 1 })" />
            <span class="condition-editor__among">{{ t('discounts.form.itemsAmong', Number(condition.quantity) || 0) }}</span>
        </div>
        <TargetSearch
            v-model="condition.targets"
            :products="products"
            :categories="categories"
            :label="t('discounts.form.conditionTargets', { number: index + 1 })"
            :invalid-at="(position) => Boolean(targetErrors[position])"
        />
        <IconButton
            class="condition-editor__remove"
            :icon="Trash2"
            :label="t('discounts.form.removeCondition', { number: index + 1 })"
            :disabled="!removable"
            @click="emit('remove')"
        />
        <span v-if="targetMessage" class="condition-editor__error" role="alert">{{ targetMessage }}</span>
        <span v-if="error" class="condition-editor__error" role="alert">{{ error }}</span>
    </div>
</template>

<style scoped>
.condition-editor {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: var(--space-3);
    padding: var(--space-3) var(--space-4);
    border: 0.0625rem solid var(--color-border-strong);
    border-radius: var(--radius);
}

.condition-editor--invalid { border-color: var(--color-danger); }
.condition-editor > :not(.condition-editor__sentence, .condition-editor__remove) { grid-column: 1 / -1; }
.condition-editor__sentence { grid-column: 1; grid-row: 1; display: flex; align-items: center; gap: var(--space-2); font-size: var(--font-size-md); }
.condition-editor__quantity { flex: 0 0 6.5rem; width: 6.5rem; }
.condition-editor__remove { grid-column: 2; grid-row: 1; }
.condition-editor__among { flex: 1; }
.condition-editor__error { margin: 0; color: var(--color-danger); font-size: var(--font-size-md); }
</style>
