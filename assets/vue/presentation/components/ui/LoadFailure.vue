<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from './BaseButton.vue';
import Notice from './Notice.vue';
import { describeError } from '../../../application/describeError.ts';

const props = withDefaults(defineProps<{ error: Error; linked?: boolean }>(), { linked: false });
const emit = defineEmits<{ retry: [] }>();
const { t } = useI18n();
const retrying = ref(false);
const notFound = computed(() => 'status' in props.error && props.error.status === 404);
const showRetry = computed(() => !notFound.value || !props.linked);

watch(() => props.error, () => { retrying.value = false; });

function retry() {
    retrying.value = true;
    emit('retry');
}
</script>

<template>
    <Notice tone="danger" role="alert" class="load-failure">
        <span>{{ notFound ? t('common.notFound') : `${t('common.loadFailed')} ${describeError(error).message}` }}</span>
        <BaseButton v-if="showRetry" variant="secondary" :loading="retrying" @click="retry">{{ t('common.retry') }}</BaseButton>
    </Notice>
</template>

<style scoped>
.load-failure { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); }
</style>
