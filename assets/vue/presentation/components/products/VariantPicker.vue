<script setup lang="ts">
import { textsOr } from '../../../domain/choices.ts';
import { computed, watch } from 'vue';
import { ToggleGroupItem, ToggleGroupRoot } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import EmptyState from '../ui/EmptyState.vue';
import { sameVariant } from '../../../domain/variantLabel.ts';

const props = withDefaults(defineProps<{ options: string[]; empty?: string | null | undefined; required?: boolean }>(), { empty: null, required: false });
const selected = defineModel<string[]>({ required: true });
const { t } = useI18n();


const choices = computed(() => [
    ...props.options,
    ...selected.value.filter((label) => !props.options.some((option) => sameVariant(option, label))),
]);

const ordered = computed({
    get: () => selected.value,
    set: (labels: string[]) => {
        if (props.required && labels.length === 0) {
            return;
        }
        selected.value = choices.value.filter((choice) => labels.includes(choice));
    },
});

watch(() => [props.required, props.options], () => {
    const [first] = props.options;
    if (props.required && first !== undefined && selected.value.length === 0) {
        selected.value = [first];
    }
}, { immediate: true });
</script>

<template>
    <ToggleGroupRoot v-if="choices.length" :model-value="ordered" @update:model-value="ordered = textsOr($event, ordered)" type="multiple" class="variant-picker" :aria-label="t('products.variantPicker.label')">
        <ToggleGroupItem v-for="choice in choices" :key="choice" :value="choice" class="chip chip--accent variant-picker__chip">{{ choice }}</ToggleGroupItem>
    </ToggleGroupRoot>
    <EmptyState v-else>{{ empty ?? t('products.variantPicker.empty') }}</EmptyState>
</template>

<style scoped>
.variant-picker { display: flex; flex-wrap: wrap; gap: var(--space-2); padding-top: 0.125rem; }

.variant-picker__chip { min-width: 2.75rem; max-width: 100%; white-space: normal; overflow-wrap: anywhere; }
</style>
