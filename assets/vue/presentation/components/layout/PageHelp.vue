<script setup>
import { CollapsibleContent, CollapsibleRoot, CollapsibleTrigger } from 'reka-ui';
import { useI18n } from 'vue-i18n';

defineProps({
    summary: { type: String, required: true },
});
const { t } = useI18n();
</script>

<template>
    <CollapsibleRoot class="page-help">
        <p class="page-help__summary">
            {{ summary }}
            <CollapsibleTrigger class="page-help__toggle">{{ t('ui.pageHelp') }}</CollapsibleTrigger>
        </p>
        <CollapsibleContent class="page-help__content"><slot /></CollapsibleContent>
    </CollapsibleRoot>
</template>

<style scoped>
.page-help__summary { margin: 0; }

.page-help__toggle {
    padding: 0;
    border: none;
    background: none;
    color: var(--color-accent-strong);
    cursor: pointer;
    text-decoration: underline;
    text-underline-offset: 0.1875rem;
}

.page-help__content { max-width: 48rem; margin: var(--space-2) 0 0; color: var(--color-muted); }
</style>
