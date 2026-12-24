<script setup>
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import Notice from '../ui/Notice.vue';

const props = defineProps({
    services: { type: Array, required: true },
});
const { t } = useI18n();

const total = computed(() => props.services.reduce((sum, service) => sum + service.count, 0));
const message = computed(() => (props.services.length === 1
    ? t('import.notice.count', { service: props.services[0].label }, total.value)
    : t('import.notice.total', { services: props.services.map((service) => service.label).join(', ') }, total.value)));
</script>

<template>
    <Notice role="status">
        {{ message }}
        <template #action><a href="/settings" :aria-label="t('import.notice.link')">{{ t('import.notice.action') }}</a></template>
    </Notice>
</template>
