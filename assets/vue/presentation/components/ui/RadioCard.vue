<script setup lang="ts">
import { RadioGroupIndicator, RadioGroupItem } from 'reka-ui';
import { Check } from '@lucide/vue';

withDefaults(defineProps<{ description?: string | undefined; dot?: boolean }>(), { description: undefined, dot: true });
</script>

<template>
    <RadioGroupItem class="radio-card">
        <span v-if="dot" class="radio-card__ring"><RadioGroupIndicator class="radio-card__dot" /></span>
        <span v-if="description" class="radio-card__text"><span class="radio-card__title"><slot /></span>{{ ' ' }}<span class="radio-card__description">{{ description }}</span></span>
        <slot v-else />
        <span v-if="!dot" class="radio-card__check"><RadioGroupIndicator><Check size="1rem" aria-hidden="true" /></RadioGroupIndicator></span>
    </RadioGroupItem>
</template>

<style scoped>
.radio-card {
    display: flex;
    align-items: flex-start;
    gap: var(--space-3);
    padding: var(--space-2) var(--space-3);
    border: 0.0625rem solid var(--color-border);
    border-radius: var(--radius);
    background: var(--color-surface);
    text-align: left;
    cursor: pointer;
    transition: border-color var(--transition), background var(--transition);
}

.radio-card__text { display: flex; flex-direction: column; min-width: 0; overflow-wrap: anywhere; }
.radio-card__title { font-weight: 500; }
.radio-card__description { color: var(--color-muted); font-size: var(--font-size-sm); }

.radio-card:hover:not([data-disabled], [data-state='checked']) { border-color: var(--color-border-strong); }
.radio-card[data-disabled], .radio-card:disabled { opacity: 0.6; cursor: not-allowed; }
.radio-card[data-state='checked'] { border-color: var(--color-ink); background: var(--color-bg); }

.radio-card__ring {
    display: inline-flex;
    flex: none;
    align-items: center;
    justify-content: center;
    width: 1rem;
    height: 1rem;
    margin-top: 0.125rem;
    border: 0.0625rem solid var(--color-border-strong);
    border-radius: 50%;
    background: var(--color-surface);
}

.radio-card[data-state='checked'] .radio-card__ring { border-color: var(--color-ink); }
.radio-card__check { display: inline-flex; flex: none; width: 1rem; color: var(--color-ink); }
.radio-card__dot { width: 0.5rem; height: 0.5rem; border-radius: 50%; background: var(--color-ink); }
</style>
