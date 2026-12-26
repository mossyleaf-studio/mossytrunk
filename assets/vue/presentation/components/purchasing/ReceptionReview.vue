<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import type { SupplierOrderLine } from '../../../domain/supplierOrder.ts';
import type { FieldErrors } from '../../composables/useFormSubmit.ts';
import BaseButton from '../ui/BaseButton.vue';
import DataTable from '../ui/DataTable.vue';
import FieldError from '../ui/FieldError.vue';
import FormErrors from '../ui/FormErrors.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import QuantityGap from '../ui/QuantityGap.vue';

defineProps<{
    rows: { line: SupplierOrderLine; count: number | null | undefined; gap: number | undefined; unitCost: number | null; error: string | undefined }[];
    errors: FieldErrors;
    saving: boolean;
}>();
const emit = defineEmits<{ previous: []; validate: [] }>();
const { t } = useI18n();
</script>

<template>
    <section class="reception-review">
        <h3 class="reception-review__title" tabindex="-1">{{ t('purchasing.reception.reviewTitle') }}</h3>
        <DataTable class="reception-review__table" fit :items="rows">
            <template #head>
                <tr>
                    <th>{{ t('purchasing.reception.product') }}</th>
                    <th class="data-table__cell--number">{{ t('purchasing.reception.ordered') }}</th>
                    <th class="data-table__cell--number">{{ t('purchasing.reception.received') }}</th>
                    <th class="data-table__cell--number">{{ t('purchasing.reception.realUnitCost') }}</th>
                </tr>
            </template>
            <template #default="{ rows: page }">
                <tr v-for="{ line, count, gap, unitCost, error } in page" :key="line.id">
                    <td>
                        {{ line.label }}
                        <FieldError v-if="error">{{ error }}</FieldError>
                    </td>
                    <td class="data-table__cell--number">
                        <span class="reception-review__caption">{{ t('purchasing.reception.ordered') }}</span>
                        {{ line.orderedQuantity }}
                    </td>
                    <td class="data-table__cell--number">
                        <span class="reception-review__caption">{{ t('purchasing.reception.received') }}</span>
                        <QuantityGap :gap="gap" surplus="success" />
                        {{ count }}
                    </td>
                    <td class="data-table__cell--number">
                        <span class="reception-review__caption">{{ t('purchasing.reception.realUnitCost') }}</span>
                        <MoneyAmount v-if="unitCost !== null" :cents="unitCost" />
                        <span v-else class="reception-review__muted">{{ t('purchasing.reception.nothingReceived') }}</span>
                    </td>
                </tr>
            </template>
        </DataTable>
        <p class="reception-review__hint">{{ t('purchasing.reception.reviewHint') }}</p>
        <FormErrors :errors="errors" />
        <div class="actions-row">
            <BaseButton variant="ghost" data-focus="previous" @click="emit('previous')">{{ t('purchasing.reception.previous') }}</BaseButton>
            <BaseButton data-focus="validate" :loading="saving" @click="emit('validate')">{{ t('purchasing.reception.validate') }}</BaseButton>
        </div>
    </section>
</template>

<style scoped>
.reception-review__table { container-type: inline-size; }
.reception-review__table td:first-child { min-width: 9rem; overflow-wrap: anywhere; }
.reception-review__caption { display: none; }
.reception-review__hint { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.reception-review__muted { color: var(--color-subtle); }

@container (max-width: 34rem) {
    .reception-review__table :deep(table),
    .reception-review__table :deep(tbody) { display: block; }
    .reception-review__table :deep(thead) { position: absolute; width: 0.0625rem; height: 0.0625rem; overflow: hidden; clip-path: inset(50%); }
    .reception-review__table tr { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); padding: var(--space-3) 0; border-bottom: 0.0625rem solid var(--color-border); }
    .reception-review__table tr td { height: auto; padding: 0; border: none; }
    .reception-review__table tr td:first-child { flex-basis: 100%; }
    .reception-review__caption { display: inline; margin-right: var(--space-1); color: var(--color-muted); }
}
</style>
