<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import BaseCard from '../ui/BaseCard.vue';
import ConfirmButton from '../ui/ConfirmButton.vue';
import { useCommissionDocuments } from '../../composables/useCommissionDocuments.ts';
import { useMutation } from '../../composables/useMutation.ts';
import type { DocumentKind } from '../../types/commission.ts';

const props = defineProps<{ commissionId: string; documents: DocumentKind[]; reload: () => Promise<unknown> }>();

const { t } = useI18n();
const { url, attach, detach } = useCommissionDocuments();
const { run, busy } = useMutation({ reload: () => props.reload() });
const kinds: DocumentKind[] = ['quote', 'invoice'];
const pickers: Partial<Record<DocumentKind, HTMLInputElement>> = {};

const register = (kind: DocumentKind, element: unknown) => {
    if (element instanceof HTMLInputElement) pickers[kind] = element;
};
const choose = (kind: DocumentKind) => pickers[kind]?.click();

async function picked(kind: DocumentKind, event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    const done = props.documents.includes(kind) ? 'replaced' : 'added';
    await run(() => attach(props.commissionId, kind, file), t(`commissions.documents.${kind}.${done}`));
}

const onRemove = (kind: DocumentKind) => run(() => detach(props.commissionId, kind), t(`commissions.documents.${kind}.removed`));
</script>

<template>
    <BaseCard :title="t('commissions.documents.title')">
        <ul class="commission-documents">
            <li v-for="kind in kinds" :key="kind" class="commission-documents__row">
                <div class="commission-documents__body">
                    <p class="commission-documents__name">{{ t(`commissions.documents.${kind}.name`) }}</p>
                    <p class="commission-documents__state">{{ t(documents.includes(kind) ? 'commissions.documents.attached' : 'commissions.documents.missing') }}</p>
                </div>
                <div class="commission-documents__actions">
                    <template v-if="documents.includes(kind)">
                        <BaseButton variant="secondary" :href="url(commissionId, kind)" download data-turbo="false">{{ t(`commissions.documents.${kind}.download`) }}</BaseButton>
                        <ConfirmButton
                            variant="secondary"
                            :label="t(`commissions.documents.${kind}.replace`)"
                            :message="t(`commissions.documents.${kind}.replaceMessage`)"
                            @confirm="choose(kind)"
                        />
                        <ConfirmButton
                            destructive
                            variant="delete"
                            :label="t(`commissions.documents.${kind}.remove`)"
                            :message="t('commissions.documents.removeMessage')"
                            @confirm="onRemove(kind)"
                        />
                    </template>
                    <BaseButton v-else variant="secondary" :disabled="busy" @click="choose(kind)">{{ t(`commissions.documents.${kind}.add`) }}</BaseButton>
                    <input
                        :ref="(element) => register(kind, element)"
                        class="commission-documents__picker"
                        type="file"
                        accept=".pdf,application/pdf"
                        tabindex="-1"
                        :aria-label="t(`commissions.documents.${kind}.file`)"
                        @change="picked(kind, $event)"
                    >
                </div>
            </li>
        </ul>
    </BaseCard>
</template>

<style scoped>
.commission-documents { margin: 0; padding: 0; list-style: none; }
.commission-documents__row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-4); padding: var(--space-3) 0; border-top: 0.0625rem solid var(--color-border); }
.commission-documents__row:first-child { border-top: none; padding-top: 0; }
.commission-documents__row:last-child { padding-bottom: 0; }
.commission-documents__name { margin: 0; font-weight: 600; }
.commission-documents__state { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
.commission-documents__actions { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3); }
.commission-documents__picker { display: none; }
</style>
