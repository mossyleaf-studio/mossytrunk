<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseSelect from '../ui/BaseSelect.vue';
import FormRow from '../ui/FormRow.vue';
import { formatLongMonth } from '../../../i18n/useDate.ts';
import { localDay } from '../../../domain/days.ts';

const model = defineModel<string>({ required: true });
const { t } = useI18n();
const YEARS_AHEAD = 3;

const options = computed(() => {
    const thisYear = Number(localDay().slice(0, 4));
    const years = [...new Set([...Array.from({ length: YEARS_AHEAD + 1 }, (_, index) => thisYear + index), Number(model.value.slice(0, 4)) || thisYear])].sort();

    return years.flatMap((year) => Array.from({ length: 12 }, (_, index) => {
        const value = `${year}-${String(index + 1).padStart(2, '0')}`;

        return { value, label: formatLongMonth(value) };
    })).filter(({ value }) => value >= localDay().slice(0, 7) || value === model.value);
});
</script>

<template>
    <FormRow tracks="1">
        <BaseSelect v-model="model" :options="options" :aria-label="t('events.form.month')" :placeholder="t('events.form.month')" />
    </FormRow>
</template>
