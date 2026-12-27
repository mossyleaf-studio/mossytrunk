<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseSelect from '../ui/BaseSelect.vue';
import { LANGUAGES, currentLanguage } from '../../../i18n/locale.ts';
import { useLanguage } from '../../../application/useLanguage.ts';

const { t } = useI18n();
const { choose } = useLanguage();
const language = ref(currentLanguage());
const options = LANGUAGES.map(({ value, label }) => ({ value, label }));

function onChange(value: string) {
    if (value !== currentLanguage()) void choose(value);
}
</script>

<template>
    <BaseSelect :model-value="language" :options="options" size="small" :aria-label="t('common.language')" @update:model-value="onChange" />
</template>
