<script setup>
defineProps({
    label: { type: String, required: true },
    size: { type: String, default: 'auto' },
    as: { type: String, default: 'div' },
});
</script>

<template>
    <component :is="as" :class="['purchase-line-field', `purchase-line-field--${size}`]">
        <span class="purchase-line-field__label" :aria-hidden="as === 'div' ? 'true' : null">{{ label }}</span>
        <slot />
    </component>
</template>

<style scoped>
.purchase-line-field { display: flex; flex-direction: column; gap: var(--space-1); min-width: 0; }
.purchase-line-field__label { color: var(--color-muted); font-size: var(--font-size-sm); }
.purchase-line-field--wide { flex: 1 1 100%; }
.purchase-line-field--quantity { flex: 0 0 9.5rem; }
.purchase-line-field--price { flex: 0 0 7.5rem; }
.purchase-line-field--auto { flex: 0 0 auto; }
</style>
