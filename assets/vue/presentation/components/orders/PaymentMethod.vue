<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { Banknote, CreditCard, Wallet } from '@lucide/vue';

const props = withDefaults(defineProps<{ method?: string | null | undefined }>(), { method: null });

const { t } = useI18n();

const shown = computed(() => {
    const methods: Record<string, { icon: typeof CreditCard; label: string }> = {
        card: { icon: CreditCard, label: t('orders.payment.card') },
        cash: { icon: Banknote, label: t('orders.payment.cash') },
        mixed: { icon: Wallet, label: t('orders.payment.mixed') },
    };
    return methods[props.method ?? ''] ?? null;
});
</script>

<template>
    <span v-if="shown" class="payment-method">
        <component :is="shown.icon" size="0.875rem" :stroke-width="1.75" aria-hidden="true" />
        {{ shown.label }}
    </span>
</template>

<style scoped>
.payment-method { display: inline-flex; align-items: center; gap: var(--space-1); white-space: nowrap; }
</style>
