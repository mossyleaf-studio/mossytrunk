<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import FormErrors from '../ui/FormErrors.vue';
import FormField from '../ui/FormField.vue';
import { toBasisPoints } from '../../../domain/cents.ts';
import { useFormDirty } from '../../composables/useFormDirty.ts';
import { useFormSubmit } from '../../composables/useFormSubmit.ts';
import type { ContributionYear } from '../../../domain/accounting.ts';

const props = defineProps<{ years: ContributionYear[]; submit: (years: ContributionYear[]) => Promise<unknown> }>();
const emit = defineEmits<{ saved: [] }>();
const { t } = useI18n();

const KINDS = ['sales', 'commissions'] as const;
const percentFormat: Intl.NumberFormatOptions = { style: 'unit', unit: 'percent', minimumFractionDigits: 2, maximumFractionDigits: 2 };
interface Row { year: number; sales: number | undefined; commissions: number | undefined }
const isFilled = (row: Row): row is Row & Record<(typeof KINDS)[number], number> => KINDS.every((kind) => Number.isFinite(row[kind]));
const rows = ref<Row[]>(props.years.map(({ year, sales, commissions }) => ({ year, sales: sales / 100, commissions: commissions / 100 })));
const { saving, errors, saved, run } = useFormSubmit('form', { byField: false });
const dirty = ref(false);
const { settle } = useFormDirty(dirty, () => rows.value);

const onSubmit = () => run(async () => {
    const filled = rows.value;
    if (!filled.every(isFilled)) {
        throw new Error(t('settings.contributions.required'));
    }
    await props.submit(filled.map(({ year, sales, commissions }) => ({ year, sales: toBasisPoints(sales), commissions: toBasisPoints(commissions) })));
    settle();
    emit('saved');
});
</script>

<template>
    <form class="contribution-rates-form" novalidate @submit.prevent="onSubmit">
        <fieldset class="form-lock" :disabled="saving">
            <FormErrors :errors="errors" />
            <p class="contribution-rates-form__intro">{{ t('settings.contributions.intro') }}</p>
            <section v-for="row in rows" :key="row.year" class="contribution-rates-form__year" :aria-label="String(row.year)">
                <h3 class="contribution-rates-form__title">{{ row.year }}</h3>
                <FormField v-for="kind in KINDS" :key="kind" as="group" :label="t(`settings.contributions.${kind}`)">
                    <BaseNumberField
                        v-model="row[kind]"
                        :min="0"
                        :max="100"
                        :step="0.1"
                        :step-snapping="false"
                        :format-options="percentFormat"
                        :label="t(`settings.contributions.${kind}Of`, { year: row.year })"
                        class="contribution-rates-form__field"
                    />
                </FormField>
            </section>
            <div class="actions-row">
                <BaseButton type="submit" :loading="saving" :saved="saved">{{ t('settings.contributions.save') }}</BaseButton>
            </div>
        </fieldset>
    </form>
</template>

<style scoped>
.contribution-rates-form { display: flex; flex-direction: column; gap: var(--space-4); }
.contribution-rates-form__intro { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.contribution-rates-form__year { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-3) var(--space-5); }
.contribution-rates-form__title { width: 4rem; margin: 0; font-size: var(--font-size-lg); line-height: 2.5rem; }
.contribution-rates-form__field { width: 9rem; }

@media (max-width: 40rem) {
    .contribution-rates-form__title { width: 100%; line-height: inherit; }
}
</style>
