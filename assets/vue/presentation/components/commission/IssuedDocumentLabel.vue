<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { invoiceNumber } from '../../../composables/useCommissionDocuments.ts';
import { formatDate } from '../../../composables/useDate.ts';
import type { DocumentKind, IssuedDocument } from '../../../domain/commission.ts';

defineProps<{ kind: DocumentKind; document: IssuedDocument }>();

const { t } = useI18n();
const names: Record<DocumentKind, string> = { quote: 'commissions.documents.quote.numbered', invoice: 'commissions.documents.issued.name' };
</script>

<template>
    <div>
        <p class="issued-document__name">{{ t(names[kind], { number: invoiceNumber(document.number) }) }}</p>
        <p class="issued-document__facts">
            {{ formatDate(document.issuedOn) }}
            <template v-if="document.replaces">· {{ t('commissions.documents.issued.replaces', { number: invoiceNumber(document.replaces) }) }}</template>
        </p>
    </div>
</template>

<style scoped>
.issued-document__name { margin: 0; font-weight: 600; }
.issued-document__facts { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
</style>
