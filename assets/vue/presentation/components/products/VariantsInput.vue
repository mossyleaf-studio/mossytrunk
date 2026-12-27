<script setup lang="ts">
import { computed, nextTick, watch } from 'vue';
import { X } from '@lucide/vue';
import { TagsInputInput, TagsInputItem, TagsInputItemDelete, TagsInputItemText, TagsInputRoot } from 'reka-ui';
import { useI18n } from 'vue-i18n';
import { useDirtyReport } from '../../../application/dirtyForms.ts';
import { sameVariant } from '../../../domain/variantLabel.ts';

withDefaults(defineProps<{ inputLabel?: string | null | undefined; placeholder?: string | null | undefined; itemLabel?: string | null | undefined }>(), { inputLabel: null, placeholder: null, itemLabel: null });
const variants = defineModel<string[]>({ required: true });
const unique = computed({
    get: () => variants.value,
    set: (labels: string[]) => {
        variants.value = labels.filter((label, index) => label.trim() !== '' && labels.findIndex((other) => sameVariant(other, label)) === index);
    },
});
const { t } = useI18n();
const markPending = useDirtyReport();
let field: HTMLInputElement | null = null;

async function readPending(input: EventTarget | null = field) {
    field = input instanceof HTMLInputElement ? input : field;
    await nextTick();
    if (field?.isConnected) markPending(field.value.trim() !== '');
}

watch(variants, () => readPending());

function addTyped({ target }: Event) {
    if (!(target instanceof HTMLElement)) return;
    target.blur();
    target.focus({ preventScroll: true });
}
</script>

<template>
    <TagsInputRoot v-model="unique" add-on-blur add-on-paste class="control variants-input">
        <TagsInputItem v-for="variant in variants" :key="variant" :value="variant" class="variants-input__chip">
            <TagsInputItemText />
            <TagsInputItemDelete class="variants-input__remove" :aria-label="t('products.variantsInput.remove', { item: itemLabel ?? t('products.variantsInput.itemLabel'), variant })">
                <X size="0.75rem" aria-hidden="true" />
            </TagsInputItemDelete>
        </TagsInputItem>
        <TagsInputInput class="variants-input__field" :max-length="100" :placeholder="placeholder ?? t('products.variantsInput.placeholder')" :aria-label="inputLabel ?? t('products.variantsInput.inputLabel')" @keypress.enter.prevent @keydown.esc="addTyped" @input="readPending($event.target)" @blur="readPending($event.target)" />
    </TagsInputRoot>
</template>

<style scoped>
.variants-input {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-1);
    padding: var(--space-1) var(--space-2);
}

.variants-input__chip {
    display: inline-flex;
    align-items: center;
    gap: var(--space-1);
    min-width: 0;
    overflow-wrap: anywhere;
    padding: 0.125rem var(--space-2);
    border-radius: var(--radius-pill);
    background: var(--color-accent-soft);
    color: var(--color-accent-strong);
    font-size: var(--font-size-md);
    animation: variants-input-chip-in var(--transition);
}

.variants-input__chip[data-state="active"] { outline: 0.125rem solid var(--color-accent); }

.variants-input__remove {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: none;
    background: none;
    cursor: pointer;
    color: inherit;
    padding: 0;
    line-height: 1;
}

.variants-input .variants-input__field {
    flex: 1;
    min-width: 10rem;
    min-height: auto;
    padding: var(--space-1);
    border: none;
    background: none;
    box-shadow: none;
    outline: none;
}

.variants-input .variants-input__field:focus { border: none; box-shadow: none; }

@keyframes variants-input-chip-in { from { opacity: 0; transform: scale(0.9); } }
</style>
