<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import Callout from '../ui/Callout.vue';
import { formatDate, formatDateSpan } from '../../../composables/useDate.ts';
import { ownerUrl } from '../../../composables/usePlanning.ts';
import type { CommissionWorkPreview } from '../../../domain/commissionWork.ts';

defineProps<{ preview: CommissionWorkPreview }>();
const { t } = useI18n();
</script>

<template>
    <section class="commission-work-changes" :aria-label="t('planning.commission.changes')">
        <p>{{ t('planning.commission.span', { dates: formatDateSpan(preview.start, preview.end) }) }}</p>
        <Callout v-if="preview.afterDelivery" tone="warning">{{ t('planning.commission.afterDelivery') }}</Callout>
        <h3 class="subheading">{{ t('planning.commission.changes') }}</h3>
        <p v-if="!preview.moved.length && !preview.tight.length">{{ t('planning.commission.nothingMoves') }}</p>
        <ul v-else>
            <li v-for="moved in preview.moved" :key="moved.id">
                <a :href="ownerUrl(moved)">{{ moved.name }}</a>
                {{ t('planning.commission.moves', { from: formatDate(moved.from), to: formatDate(moved.to) }) }}
            </li>
            <li v-for="tight in preview.tight" :key="tight.id" class="commission-work-changes__tight">
                <a :href="ownerUrl(tight)">{{ tight.name }}</a>
                {{ t('planning.commission.noLongerFits', { event: tight.event }) }}
            </li>
        </ul>
    </section>
</template>

<style scoped>
.commission-work-changes { display: flex; flex-direction: column; gap: var(--space-2); overflow-wrap: anywhere; }
.commission-work-changes p, .commission-work-changes ul { margin: 0; }
.commission-work-changes ul { padding-left: var(--space-4); }
.commission-work-changes__tight { color: var(--color-danger); }
</style>
