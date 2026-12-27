<script setup lang="ts" generic="Value extends string | number">
import type { OrNone } from '../../../domain/orNone.ts';
import { computed, ref } from 'vue';
import { Check, ChevronDown } from '@lucide/vue';
import {
    SelectContent,
    SelectItem,
    SelectItemIndicator,
    SelectItemText,
    SelectPortal,
    SelectRoot,
    SelectTrigger,
    SelectValue,
    SelectViewport,
    SelectArrow,
} from 'reka-ui';
import { useI18n } from 'vue-i18n';

const { t } = useI18n();

defineOptions({ inheritAttrs: false });

const props = withDefaults(defineProps<{
    options: { value: Value; label: string; disabled?: boolean }[];
    modelValue?: OrNone<Value> | undefined;
    placeholder?: string | undefined;
    size?: 'default' | 'small';
}>(), { modelValue: '', placeholder: undefined, size: 'default' });
const emit = defineEmits<{ 'update:modelValue': [value: Value] }>();

const open = ref(false);

const NONE = '__none__';
const toItemValue = (value: Value) => (value === '' ? NONE : String(value));

const items = computed(() => props.options.map((option) => ({ ...option, itemValue: toItemValue(option.value) })));

const selected = computed({
    get: () => {
        const item = items.value.find((option) => option.value === props.modelValue);
        return item ? item.itemValue : '';
    },
    set: (itemValue: string) => {
        const item = items.value.find((option) => option.itemValue === itemValue);
        if (item && item.value !== props.modelValue) emit('update:modelValue', item.value);
    },
});

function focusPressed(event: PointerEvent) {
    (event.currentTarget as HTMLElement).focus();
}
</script>

<template>
    <SelectRoot v-model="selected" v-model:open="open">
        <SelectTrigger :class="['control', 'select', `select--${size}`]" v-bind="$attrs" @pointerdown="focusPressed">
            <SelectValue class="select__value" :placeholder="placeholder ?? t('common.choose')" :title="options.find((option) => option.value === modelValue)?.label" />
            <ChevronDown class="select__chevron" size="1rem" aria-hidden="true" />
        </SelectTrigger>
        <SelectPortal>
            <SelectContent class="popover select__content" position="popper" :side-offset="4" :disable-outside-pointer-events="open">
                <SelectViewport class="select__viewport">
                    <SelectItem
                        v-for="item in items"
                        :key="item.itemValue"
                        :value="item.itemValue"
                        :disabled="item.disabled === true"
                        class="popover__item"
                    >
                        <SelectItemText class="select__item-text">{{ item.label }}</SelectItemText>
                        <SelectItemIndicator class="popover__indicator">
                            <Check size="0.875rem" aria-hidden="true" />
                        </SelectItemIndicator>
                    </SelectItem>
                </SelectViewport>
                <SelectArrow :width="0" :height="0" />
            </SelectContent>
        </SelectPortal>
    </SelectRoot>
</template>

<style scoped>
.select {
    display: inline-flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-2);
    color: var(--color-text);
    text-align: left;
    cursor: pointer;
}

.select--small { width: auto; min-height: 2rem; padding: var(--space-1) var(--space-2); }

.select:hover { border-color: var(--color-ink); }

.select__value { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.select[data-placeholder] .select__value { color: var(--color-subtle); }
.select__chevron { flex-shrink: 0; color: var(--color-muted); transition: transform var(--transition); }
.select[data-state="open"] .select__chevron { transform: rotate(180deg); }
</style>

<style>

.select__content {
    min-width: var(--reka-select-trigger-width);
    max-width: min(24rem, 90vw);
    max-height: var(--reka-select-content-available-height);
    overflow: hidden;
}

.select__viewport { padding: var(--space-1); }
.select__item-text { min-width: 0; overflow-wrap: anywhere; }


</style>
