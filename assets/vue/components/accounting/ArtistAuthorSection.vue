<script setup lang="ts">
import { computed, ref } from 'vue';
import { I18nT, useI18n } from 'vue-i18n';
import { CircleCheck } from '@lucide/vue';
import BaseButton from '../ui/BaseButton.vue';
import BaseSelect from '../ui/BaseSelect.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import DataTable from '../ui/DataTable.vue';
import MoneyAmount from '../ui/MoneyAmount.vue';
import Notice from '../ui/Notice.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { formatDate, formatDateTime } from '../../composables/useDate.ts';
import { formatContributionRate } from '../../composables/useMoney.ts';
import { PERIOD_STATUSES, periodStatusLabel } from '../../composables/useAccounting.ts';
import { defaultArtistYear } from '../../composables/useArtistAuthor.ts';
import type { ArtistAuthorYear, PaidCommission } from '../../types/accounting.ts';

const URSSAF_URL = 'https://www.artistes-auteurs.urssaf.fr/aa/accueil';

const props = defineProps<{ years: ArtistAuthorYear[]; saving: boolean; error?: Error }>();
const emit = defineEmits<{ retry: []; declare: [year: number]; withdraw: [year: number] }>();
const { t } = useI18n();

const picked = ref<number>();
const shown = computed(() => props.years.find((entry) => entry.year === picked.value) ?? defaultArtistYear(props.years));
const options = computed(() => props.years.map((entry) => ({ value: String(entry.year), label: String(entry.year) })));

const rowsOf = (slot: object) => (slot as { rows: PaidCommission[] }).rows;

function send(action: 'declare' | 'withdraw', year: number) {
    picked.value = year;
    if (action === 'declare') emit('declare', year);
    else emit('withdraw', year);
}
</script>

<template>
    <section v-if="shown" class="artist-author" aria-labelledby="artist-author-title">
        <header class="artist-author__toolbar">
            <h2 id="artist-author-title" class="artist-author__heading">{{ t('accounting.artist.title') }}</h2>
            <BaseSelect :model-value="String(shown.year)" :options="options" :aria-label="t('accounting.artist.year')" size="small" @update:model-value="picked = Number($event)" />
        </header>

        <section class="artist-author__slip" :aria-label="t('accounting.artist.label', { year: shown.year })">
            <header class="artist-author__header">
                <h3 class="artist-author__year">{{ shown.year }}</h3>
                <StatusBadge :tone="PERIOD_STATUSES[shown.status].tone">{{ periodStatusLabel(shown.status) }}</StatusBadge>
            </header>

            <div class="artist-author__line">
                <span class="artist-author__box">
                    <span class="artist-author__box-label">{{ t('accounting.artist.income') }}</span>
                    <span class="artist-author__hint">{{ t('accounting.artist.incomeHint') }}</span>
                </span>
                <span class="artist-author__amount"><MoneyAmount :cents="shown.income" /></span>
            </div>
            <p class="artist-author__hint">{{ t('accounting.artist.gross') }}</p>

            <dl class="artist-author__facts">
                <div><dt>{{ t('accounting.artist.commissionCount') }}</dt><dd>{{ shown.commissions.length }}</dd></div>
                <div><dt>{{ t('accounting.slip.contribution', { rate: formatContributionRate(shown.rate) }) }}</dt><dd><MoneyAmount :cents="shown.contribution" /></dd></div>
            </dl>

            <DataTable v-if="shown.commissions.length" :key="shown.year" :items="shown.commissions" :error="error" @retry="emit('retry')">
                <template #head>
                    <tr>
                        <th>{{ t('accounting.artist.commission') }}</th>
                        <th>{{ t('accounting.artist.customer') }}</th>
                        <th>{{ t('accounting.artist.paidOn') }}</th>
                        <th class="data-table__cell--number">{{ t('accounting.artist.amount') }}</th>
                    </tr>
                </template>
                <template #default="slot">
                    <tr v-for="commission in rowsOf(slot)" :key="commission.id">
                        <td class="data-table__cell--truncate artist-author__commission" :title="commission.title"><a :href="`/commissions/${commission.id}`">{{ commission.title }}</a></td>
                        <td class="data-table__cell--truncate" :title="commission.customerName">{{ commission.customerName }}</td>
                        <td class="artist-author__date">{{ formatDate(commission.paidOn) }}</td>
                        <td class="data-table__cell--number"><MoneyAmount :cents="commission.total" /></td>
                    </tr>
                </template>
            </DataTable>

            <Notice v-if="shown.status === 'changed'" role="status" class="artist-author__notice">
                <I18nT keypath="accounting.artist.changed">
                    <template #amount><MoneyAmount :cents="shown.declaredIncome ?? 0" /></template>
                    <template #date>{{ formatDateTime(shown.declaredAt) }}</template>
                </I18nT>
            </Notice>
            <p v-else-if="shown.status === 'declared'" class="artist-author__done">
                <CircleCheck size="1rem" aria-hidden="true" /> {{ t('accounting.slip.declaredOn', { date: formatDateTime(shown.declaredAt) }) }}
            </p>
            <p v-else-if="shown.status === 'current'" class="artist-author__hint">{{ t('accounting.artist.current') }}</p>
            <p v-else-if="shown.income === 0" class="artist-author__hint">{{ t('accounting.artist.noIncome') }}</p>

            <p class="artist-author__hint">
                {{ t('accounting.artist.opening', { year: shown.year, next: shown.year + 1 }) }}
                <a :href="URSSAF_URL" target="_blank" rel="noopener">{{ t('accounting.artist.urssaf') }}</a>
            </p>

            <footer class="actions-row">
                <ConfirmButton
                    v-if="shown.status === 'declared' || shown.status === 'changed'"
                    variant="ghost"
                    :label="t('accounting.slip.withdraw')"
                    :title="t('accounting.artist.withdrawTitle', { year: shown.year })"
                    :confirm-label="t('accounting.slip.withdrawConfirm')"
                    :cancel-label="t('accounting.slip.keep')"
                    :message="t('accounting.artist.withdrawMessage')"
                    @confirm="send('withdraw', shown.year)"
                />
                <BaseButton v-if="shown.status === 'due' || shown.status === 'changed'" :loading="saving" @click="send('declare', shown.year)">
                    {{ t('accounting.artist.declare') }}
                </BaseButton>
            </footer>
        </section>
    </section>
</template>

<style scoped>
.artist-author { display: flex; flex-direction: column; gap: var(--space-4); }
.artist-author__toolbar { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); flex-wrap: wrap; }
.artist-author__heading { margin: 0; font-size: var(--font-size-xl); }

.artist-author__slip {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
    padding: var(--space-5);
    border: 0.0625rem solid var(--color-border);
    border-left: 0.25rem solid var(--color-subtle);
    border-radius: var(--radius);
    background: var(--color-surface);
}

.artist-author__header { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-3); }
.artist-author__year { margin: 0; font-size: var(--font-size-2xl); }

.artist-author__line {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-4);
    padding: var(--space-4);
    border: 0.0625rem dashed var(--color-border-strong);
    border-radius: var(--radius);
    background: var(--color-bg);
}

.artist-author__facts { display: flex; gap: var(--space-6); flex-wrap: wrap; margin: 0; }
.artist-author__facts dt { color: var(--color-muted); font-size: var(--font-size-sm); }
.artist-author__facts dd { margin: 0; font-weight: 600; font-variant-numeric: tabular-nums; }

.artist-author__box { display: flex; flex-direction: column; }
.artist-author__box-label { font-weight: 600; }
.artist-author__amount { font-family: var(--font-display); font-size: var(--font-size-4xl); line-height: 1; color: var(--color-ink); font-variant-numeric: tabular-nums; }
.artist-author__commission { --column-max: clamp(12rem, 24vw, 28rem); }
.artist-author__date { white-space: nowrap; }
.artist-author__notice { font-size: var(--font-size-md); }
.artist-author__done { display: flex; align-items: center; gap: var(--space-2); margin: 0; color: var(--color-accent-strong); }
.artist-author__hint { margin: 0; color: var(--color-muted); font-size: var(--font-size-md); }

@media (max-width: 40rem) {
    .artist-author__line { flex-direction: column; align-items: flex-start; }
    .artist-author__amount { font-size: var(--font-size-3xl); }
}
</style>
