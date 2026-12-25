<script setup lang="ts">
import { computed } from 'vue';
import { Ban, TriangleAlert } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import StatusBadge from '../ui/StatusBadge.vue';

const props = withDefaults(defineProps<{ units: number; low?: boolean; negative?: boolean }>(), { low: false, negative: false });

const { t } = useI18n();

const flag = computed((): { tone: 'danger' | 'warning'; icon: typeof Ban; label: string } | null => {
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
