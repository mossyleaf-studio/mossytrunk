<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import DataTable from '../ui/DataTable.vue';
import FormErrors from '../ui/FormErrors.vue';
import { toBasisPoints } from '../../composables/cents.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import type { ContributionYear } from '../../types/accounting.ts';

const props = defineProps<{ years: ContributionYear[]; submit: (years: ContributionYear[]) => Promise<unknown> }>();
const emit = defineEmits<{ saved: [] }>();
const { t } = useI18n();

const KINDS = ['sales', 'commissions'] as const;
const percentFormat = { style: 'unit', unit: 'percent', maximumFractionDigits: 2 };
const rows = ref(props.years.map(({ year, sales, commissions }) => ({ year, sales: sales / 100, commissions: commissions / 100 })));
const { saving, errors, run } = useFormSubmit('form', { byField: false });
const dirty = ref(false);
const { settle } = useFormDirty(dirty, () => rows.value);

const onSubmit = () => run(async () => {
    if (!rows.value.every((row) => KINDS.every((kind) => Number.isFinite(row[kind])))) {
        throw new Error(t('settings.contributions.required'));
    }
    await props.submit(rows.value.map(({ year, sales, commissions }) => ({ year, sales: toBasisPoints(sales), commissions: toBasisPoints(commissions) })));
    settle();
    emit('saved');
});
</script>

<template>
    <form class="contribution-rates-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <p class="contribution-rates-form__intro">{{ t('settings.contributions.intro') }}</p>
            <DataTable dense fit class="contribution-rates-form__table">
                <template #head>
                    <tr>
                        <th>{{ t('settings.contributions.year') }}</th>
                        <th v-for="kind in KINDS" :key="kind">{{ t(`settings.contributions.${kind}`) }}</th>
                    </tr>
                </template>
                <tr v-for="row in rows" :key="row.year">
                    <td>{{ row.year }}</td>
                    <td v-for="kind in KINDS" :key="kind">
                        <BaseNumberField
                            v-model="row[kind]"
                            :min="0"
                            :max="100"
                            :step="0.1"
                            :format-options="percentFormat"
                            :label="t(`settings.contributions.${kind}Of`, { year: row.year })"
                        />
                    </td>
                </tr>
            </DataTable>
            <div class="actions-row">
                <BaseButton type="submit" :loading="saving">{{ t('settings.contributions.save') }}</BaseButton>
            </div>
        </fieldset>
    </form>
</template>

<style scoped>
.contribution-rates-form__intro { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.contribution-rates-form__table { max-width: 36rem; }
</style>
