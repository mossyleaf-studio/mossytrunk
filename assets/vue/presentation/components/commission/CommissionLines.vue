<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Plus, Trash2 } from '@lucide/vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseMoneyField from '../ui/BaseMoneyField.vue';
import BaseNumberField from '../ui/BaseNumberField.vue';
import FormField from '../ui/FormField.vue';
import IconButton from '../ui/IconButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import { commissionTotal, lineTotal, typedNumber, type PricedLine } from '../../../composables/commissionTotals.ts';
import { toCents } from '../../../composables/cents.ts';
import { rowKey } from '../../../composables/useRowKey.ts';
import { intlLocale } from '../../../i18n/locale.js';

export interface DraftLine extends PricedLine {
    name: string;
    details: string;
}

const { t } = useI18n();

defineProps<{ errors: Record<string, string | undefined> }>();
const lines = defineModel<DraftLine[]>({ required: true });

const typed = ref<{ line: DraftLine; value: Partial<PricedLine> }>();
watch(lines, () => { typed.value = undefined; }, { deep: true });
const shown = computed(() => lines.value.map((line) => (typed.value?.line === line ? { ...line, ...typed.value.value } : line)));
const read = (event: Event) => typedNumber((event.target as HTMLInputElement).value, intlLocale() ?? undefined);
const typeQuantity = (line: DraftLine, event: Event) => { typed.value = { line, value: { quantity: read(event) } }; };
const typePrice = (line: DraftLine, event: Event) => { typed.value = { line, value: { unitPrice: toCents(read(event)) } }; };

const add = () => { lines.value = [...lines.value, { name: '', details: '', quantity: 1, unitPrice: null }]; };
const remove = (index: number) => { lines.value = lines.value.filter((_, position) => position !== index); };
</script>

<template>
    <div class="commission-lines">
        <div v-for="(line, index) in lines" :key="rowKey(line)" class="commission-lines__row">
            <FormField class="commission-lines__name" :label="t('commissions.lines.name')" :error="errors[`lines[${index}].name`]">
                <input v-model="line.name" type="text" maxlength="255">
            </FormField>
            <FormField as="group" :label="t('commissions.lines.quantity')" :error="errors[`lines[${index}].quantity`]" @input="typeQuantity(line, $event)" @focusout="typed = undefined">
                <BaseNumberField v-model="line.quantity" :min="1" :label="t('commissions.lines.quantity')" :format-options="{ maximumFractionDigits: 0 }" />
            </FormField>
            <FormField :label="t('commissions.lines.unitPrice')" :error="errors[`lines[${index}].unitPrice`]" @input="typePrice(line, $event)" @focusout="typed = undefined">
                <BaseMoneyField v-model="line.unitPrice" />
            </FormField>
            <FormField class="commission-lines__details" :label="t('commissions.lines.details')" :hint="t('commissions.lines.detailsHint')" :error="errors[`lines[${index}].details`]" optional>
                <textarea v-model="line.details" rows="2" maxlength="2000" />
            </FormField>
            <MoneyAmount class="commission-lines__total" :cents="lineTotal(shown[index])" />
            <IconButton class="commission-lines__remove" :icon="Trash2" variant="danger" :label="t('commissions.lines.remove', { n: index + 1 })" @click="remove(index)" />
        </div>
        <p v-if="errors.lines" class="commission-lines__error" role="alert">{{ errors.lines }}</p>
        <BaseButton variant="secondary" class="commission-lines__add" @click="add"><Plus size="1rem" aria-hidden="true" /> {{ t('commissions.lines.add') }}</BaseButton>
        <p class="commission-lines__sum"><span>{{ t('commissions.lines.total') }}</span> <MoneyAmount :cents="commissionTotal(shown)" /></p>
    </div>
</template>

<style scoped>
.commission-lines { display: flex; flex-direction: column; gap: var(--space-3); }
.commission-lines__row { display: grid; grid-template-columns: minmax(0, 1fr) 7rem 8rem 6.5rem 2rem; align-items: start; gap: var(--space-2); }
.commission-lines__details { grid-area: 2 / 1 / auto / -1; }

.commission-lines__total,
.commission-lines__row :deep(.commission-lines__remove) { align-self: start; margin-top: calc(var(--font-size) * 1.5 + var(--space-1)); }
.commission-lines__total { display: flex; align-items: center; justify-self: end; min-height: 2.375rem; }
.commission-lines__row :deep(.commission-lines__remove) { position: relative; top: var(--space-1); }
.commission-lines__add { align-self: flex-start; }
.commission-lines__error { margin: 0; color: var(--color-danger); font-size: var(--font-size-sm); }

.commission-lines__sum {
    display: flex;
    justify-content: space-between;
    margin: 0;
    padding-top: var(--space-4);
    border-top: 0.0625rem solid var(--color-border-strong);
    font-variant-numeric: tabular-nums;
    font-weight: 600;
}

@media (max-width: 40rem) {
    .commission-lines__row { grid-template-columns: 7rem minmax(0, 1fr) 2rem; }
    .commission-lines__name { grid-column: 1 / -1; }
    .commission-lines__details { grid-area: 4 / 1 / auto / -1; }
    .commission-lines__total { grid-area: 3 / 1 / auto / 3; margin-top: 0; min-height: 0; }
    .commission-lines__row :deep(.commission-lines__remove) { grid-area: 2 / 3; }
}
</style>
