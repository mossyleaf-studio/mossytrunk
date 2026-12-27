<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { SupplierOrder, SupplierOrderLine } from '../../../domain/supplierOrder.ts';
import BaseButton from '../ui/BaseButton.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import ReceptionCount from './ReceptionCount.vue';

const props = defineProps<{ line: SupplierOrderLine; position: number; total: number; currency: SupplierOrder['currency']; unitCost: number | null }>();
const emit = defineEmits<{ conform: []; enter: []; next: []; previous: [] }>();
const count = defineModel<number | null | undefined>({ required: true });
const { t } = useI18n();

const counted = computed(() => count.value !== null && count.value !== undefined);
const heading = computed(() => t('purchasing.reception.lineOf', { step: props.position, total: props.total }));
</script>

<template>
    <section :aria-label="heading">
        <p class="reception-line__progress">{{ heading }}</p>
        <h3 class="reception-line__label">{{ line.label }}</h3>

        <dl class="reception-line__figures">
            <div>
                <dt>{{ t('purchasing.reception.ordered') }}</dt>
                <dd>{{ line.orderedQuantity }}</dd>
            </div>
            <div>
                <dt>{{ t('purchasing.reception.totalCost') }}</dt>
                <dd>
                    <MoneyAmount :cents="line.landedCost" :currency="currency" />
                    <span v-if="line.landedCost !== line.totalPrice" class="reception-line__planned">{{ t('purchasing.reception.includingShares') }}</span>
                </dd>
            </div>
            <div>
                <dt>{{ t('purchasing.reception.unitCost') }}</dt>
                <dd>
                    <MoneyAmount :cents="unitCost ?? line.plannedUnitCost" />
                    <span v-if="unitCost !== null && unitCost !== line.plannedUnitCost" class="reception-line__planned">
                        {{ t('purchasing.reception.planned') }} <MoneyAmount :cents="line.plannedUnitCost" />
                    </span>
                </dd>
            </div>
        </dl>

        <ReceptionCount v-model="count" :ordered="line.orderedQuantity" @conform="emit('conform')" @next="emit('enter')" />
        <p v-if="count === 0" class="reception-line__hint">{{ t('purchasing.reception.nothingHint') }}</p>

        <div class="actions-row">
            <BaseButton variant="ghost" data-focus="previous" @click="emit('previous')">{{ position === 1 ? t('common.cancel') : t('purchasing.reception.previous') }}</BaseButton>
            <BaseButton data-focus="next" :disabled="!counted" @click="emit('next')">{{ position === total ? t('purchasing.reception.check') : t('purchasing.reception.next') }}</BaseButton>
        </div>
    </section>
</template>

<style scoped>
.reception-line__progress { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
.reception-line__figures { display: flex; flex-wrap: wrap; gap: var(--space-4) var(--space-6); margin: 0; }
.reception-line__figures dt { color: var(--color-muted); font-size: var(--font-size-sm); }
.reception-line__planned { display: block; color: var(--color-muted); font-size: var(--font-size-sm); }
.reception-line__hint { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }
</style>
