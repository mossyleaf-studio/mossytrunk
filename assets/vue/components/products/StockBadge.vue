<script setup>
import { computed } from 'vue';
import { Ban, TriangleAlert } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import StatusBadge from '../ui/StatusBadge.vue';

const props = defineProps({
    units: { type: Number, required: true },
    low: { type: Boolean, default: false },
    negative: { type: Boolean, default: false },
});

const { t } = useI18n();

const flag = computed(() => {
    if (props.negative) {
        return { tone: 'danger', icon: TriangleAlert, label: t('products.negative') };
    }
    if (props.units === 0) {
        return { tone: 'danger', icon: Ban, label: t('products.emptyStock') };
    }
    if (props.low) {
        return { tone: 'warning', icon: TriangleAlert, label: t('products.lowStock') };
    }
    return null;
});
</script>

<template>
    <StatusBadge v-if="flag" :tone="flag.tone" :icon="flag.icon">{{ flag.label }}</StatusBadge>
</template>
