<script setup lang="ts" generic="Value extends string">
import type { OrNone } from '../../../domain/orNone.ts';
import { Check, ChevronDown } from '@lucide/vue';
import {
    ComboboxAnchor,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxInput,
    ComboboxItem,
    ComboboxItemIndicator,
    ComboboxPortal,
    ComboboxRoot,
    ComboboxTrigger,
    ComboboxViewport,
} from 'reka-ui';
import { useI18n } from 'vue-i18n';
import { useTypedFilter } from '../../composables/useTypedFilter.ts';

const { t } = useI18n();

defineOptions({ inheritAttrs: false });

const props = withDefaults(defineProps<{
    options: { value: Value; label: string; disabled?: boolean }[];
    modelValue?: OrNone<Value> | undefined;
    placeholder?: string | undefined;
}>(), { modelValue: '', placeholder: undefined });
const emit = defineEmits<{ 'update:modelValue': [value: Value] }>();

const optionOf = (value: unknown) => props.options.find((option) => option.value === value);
const labelOf = (value: unknown) => optionOf(value)?.label ?? '';
const { open, opening, search, setOpen, type, matches } = useTypedFilter(() => labelOf(props.modelValue));

function choose(value: unknown) {
    const option = optionOf(value);
    if (option && option.value !== props.modelValue) emit('update:modelValue', option.value);
}
</script>

<template>
    <ComboboxRoot :model-value="modelValue" @update:model-value="choose" :open="open" @update:open="setOpen" ignore-filter open-on-click reset-search-term-on-select :reset-search-term-on-blur="false">
        <ComboboxAnchor class="control combobox">
            <ComboboxInput v-model="search" as-child :display-value="labelOf" v-bind="$attrs" @input="type" @keydown.enter.prevent>
                <input class="combobox__input" :placeholder="placeholder ?? t('ui.combobox.placeholder')">
            </ComboboxInput>
            <ComboboxTrigger class="combobox__trigger" :aria-label="t('ui.combobox.showChoices')">
                <ChevronDown size="1rem" aria-hidden="true" />
            </ComboboxTrigger>
        </ComboboxAnchor>
        <ComboboxPortal>
            <ComboboxContent :key="opening" class="popover combobox__content" position="popper" :side-offset="4" aria-live="off" @mousedown.prevent>
                <ComboboxViewport class="combobox__viewport">
                    <ComboboxEmpty class="combobox__empty">{{ t('ui.combobox.empty') }}</ComboboxEmpty>
                    <ComboboxItem
                        v-for="option in options.filter((offered) => matches(offered.label))"
                        :key="option.value"
                        :value="option.value"
                        :disabled="option.disabled === true"
                        class="popover__item"
                    >
                        <span>{{ option.label }}</span>
                        <ComboboxItemIndicator class="popover__indicator">
                            <Check size="0.875rem" aria-hidden="true" />
                        </ComboboxItemIndicator>
                    </ComboboxItem>
                </ComboboxViewport>
            </ComboboxContent>
        </ComboboxPortal>
    </ComboboxRoot>
</template>

<style scoped>
.combobox { display: flex; align-items: center; padding: 0; }

.combobox__input {
    flex: 1;
    min-width: 0;
    padding: var(--space-2) var(--space-3);
    border: none;
    background: none;
}

.combobox__input:focus { outline: none; }

.combobox__trigger {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2rem;
    align-self: stretch;
    border: none;
    background: none;
    color: var(--color-muted);
    cursor: pointer;
}

.combobox__trigger[data-state="open"] { transform: rotate(180deg); }
</style>

<style>
.combobox__content {
    width: var(--reka-combobox-trigger-width);
    max-height: min(18rem, var(--reka-combobox-content-available-height));
    overflow: hidden;
}

.combobox__viewport { max-height: inherit; padding: var(--space-1); overflow-y: auto; }


.combobox__empty { padding: var(--space-2) var(--space-3); color: var(--color-muted); font-size: var(--font-size-md); }
</style>
