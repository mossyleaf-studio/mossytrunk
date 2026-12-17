<script setup>
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from './BaseButton.vue';
import Notice from './Notice.vue';

const props = defineProps({
    error: { type: Error, required: true },
});
const emit = defineEmits(['retry']);
const { t } = useI18n();
const retrying = ref(false);

watch(() => props.error, () => { retrying.value = false; });

function retry() {
    retrying.value = true;
    emit('retry');
}
</script>

<template>
    <Notice tone="danger" role="alert" class="load-failure">
        <span>{{ t('common.loadFailed') }} {{ error.message }}</span>
        <BaseButton variant="secondary" :loading="retrying" @click="retry">{{ t('common.retry') }}</BaseButton>
    </Notice>
</template>

<style scoped>
.load-failure { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); }
</style>
