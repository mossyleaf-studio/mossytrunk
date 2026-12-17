<script setup>
import { useI18n } from 'vue-i18n';
import { Plus, Trash2 } from '@lucide/vue';
import BaseButton from '../ui/BaseButton.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import IconButton from '../ui/IconButton.vue';
import TargetRow from './TargetRow.vue';
import { rowKey } from '../../composables/useRowKey.ts';
import { emptyTarget, targetError } from '../../composables/useDiscountRuleForm.js';

const props = defineProps({
    products: { type: Array, required: true },
    types: { type: Array, required: true },
    index: { type: Number, required: true },
    errors: { type: Object, required: true },
    error: { type: String, default: undefined },
    removable: { type: Boolean, default: false },
});
const condition = defineModel({ type: Object, required: true });
const emit = defineEmits(['remove']);
const { t } = useI18n();

const targetNumber = (position) => (position === 0 ? `${props.index + 1}` : t('discounts.form.targetNumber', { condition: props.index + 1, target: position + 1 }));
</script>

<template>
    <li class="condition-editor" :data-test="`condition-${index}`">
        <BaseNumberField v-model="condition.quantity" class="condition-editor__quantity" :min="1" :label="t('discounts.form.conditionQuantity', { number: index + 1 })" />
        <span class="condition-editor__times" aria-hidden="true">×</span>
        <div class="condition-editor__group">
            <ol class="condition-editor__targets">
                <TargetRow
                    v-for="(target, position) in condition.targets"
                    :key="rowKey(target)"
                    v-model="condition.targets[position]"
                    :products="products"
                    :types="types"
                    :number="targetNumber(position)"
                    :alternative="position > 0"
                    :removable="condition.targets.length > 1"
                    :error="targetError(errors, index, position)"
                    @remove="condition.targets.splice(position, 1)"
                />
            </ol>
            <BaseButton variant="ghost" class="condition-editor__add-target" @click="condition.targets.push(emptyTarget())">
                <Plus size="1rem" aria-hidden="true" /> {{ t('discounts.form.addTarget') }}
            </BaseButton>
        </div>
        <IconButton
            class="condition-editor__remove"
            :icon="Trash2"
            :label="t('discounts.form.removeCondition', { number: index + 1 })"
            :disabled="!removable"
            @click="emit('remove')"
        />
        <span v-if="error" class="condition-editor__error" role="alert">{{ error }}</span>
    </li>
</template>

<style scoped>
.condition-editor {
    display: grid;
    grid-template-columns: 6.5rem auto minmax(0, 1fr) auto;
    grid-template-areas: "quantity times group remove";
    align-items: start;
    gap: var(--space-2);
}
.condition-editor__quantity { grid-area: quantity; }
.condition-editor__times { grid-area: times; padding-top: 0.5625rem; color: var(--color-muted); }
.condition-editor__group { grid-area: group; display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-2); min-width: 0; }
.condition-editor__targets { display: flex; flex-direction: column; gap: var(--space-3); width: 100%; margin: 0; padding: 0; list-style: none; }
.condition-editor :deep(.condition-editor__remove) { grid-area: remove; }
.condition-editor__error { grid-column: 1 / -1; margin: 0; color: var(--color-danger); font-size: var(--font-size-md); }

@container form (max-width: 28rem) {
    .condition-editor { grid-template-areas: "quantity times . remove" "group group group group"; }
}
</style>
