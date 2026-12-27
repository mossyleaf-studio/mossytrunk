<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import BaseButton from '../ui/BaseButton.vue';
import Callout from '../ui/Callout.vue';
import BaseModal from '../ui/BaseModal.vue';
import { useMutation } from '../../../application/useMutation.ts';
import { useToast } from '../../../application/useToast.ts';
import { describeError } from '../../../application/describeError.ts';
import type { DocumentKind } from '../../../domain/commission.ts';
import type { TemplatePreview } from '../../../domain/documentSettings.ts';

const props = defineProps<{
    templates: Record<DocumentKind, boolean>;
    upload: (kind: DocumentKind, file: File) => Promise<unknown>;
    preview: (kind: DocumentKind) => Promise<TemplatePreview>;
    reload: () => Promise<unknown>;
}>();

const { t } = useI18n();
const { run, busy } = useMutation();
const toast = useToast();
const kinds: DocumentKind[] = ['quote', 'invoice'];
const pickers: Partial<Record<DocumentKind, HTMLInputElement>> = {};
const shown = ref<{ url: string; missingFonts: string[] } | null>(null);
const open = ref(false);
let latest = 0;

const register = (kind: DocumentKind, element: unknown) => {
    if (element instanceof HTMLInputElement) pickers[kind] = element;
};

function release() {
    if (shown.value) URL.revokeObjectURL(shown.value.url);
    shown.value = null;
}

const closed = () => !open.value;

async function show(kind: DocumentKind) {
    const request = ++latest;
    release();
    open.value = true;
    try {
        const { pdf, missingFonts } = await props.preview(kind);
        if (request !== latest || closed()) return;
        const bytes = Uint8Array.from(atob(pdf), (character) => character.charCodeAt(0));
        shown.value = { url: URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' })), missingFonts };
    } catch (caught) {
        if (request !== latest) return;
        open.value = false;
        toast.error(describeError(caught).message);
    }
}

async function picked(kind: DocumentKind, event: Event) {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) return;
    if (!(await run(() => props.upload(kind, file), t(`settings.documents.templates.${kind}.uploaded`)))) return;
    await props.reload();
    await nextTick();
    input.parentElement?.querySelector('button')?.focus();
    await show(kind);
}

watch(open, (value) => { if (!value) release(); });
onBeforeUnmount(release);
</script>

<template>
    <div class="document-templates">
        <p class="document-templates__intro">{{ t('settings.documents.templates.intro') }}</p>
        <BaseButton variant="secondary" href="/api/document-template-example" download data-turbo="false">{{ t('settings.documents.templates.example') }}</BaseButton>
        <ul class="document-templates__list">
            <li v-for="kind in kinds" :key="kind" class="document-templates__row">
                <div>
                    <p class="document-templates__name">{{ t(`settings.documents.templates.${kind}.name`) }}</p>
                    <p class="document-templates__state">{{ t(templates[kind] ? 'settings.documents.templates.ready' : 'settings.documents.templates.missing') }}</p>
                </div>
                <div class="document-templates__actions">
                    <BaseButton v-if="templates[kind]" variant="secondary" :disabled="busy" @click="show(kind)">{{ t(`settings.documents.templates.${kind}.preview`) }}</BaseButton>
                    <BaseButton variant="secondary" :disabled="busy" @click="pickers[kind]?.click()">{{ t(`settings.documents.templates.${kind}.${templates[kind] ? 'replace' : 'add'}`) }}</BaseButton>
                    <input
                        :ref="(element) => register(kind, element)"
                        class="document-templates__picker"
                        type="file"
                        accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                        tabindex="-1"
                        :aria-label="t(`settings.documents.templates.${kind}.file`)"
                        @change="picked(kind, $event)"
                    >
                </div>
            </li>
        </ul>
        <BaseModal v-model:open="open" size="lg" :title="t('settings.documents.templates.previewTitle')">
            <p v-if="!shown" class="document-templates__loading" role="status">{{ t('settings.documents.templates.previewLoading') }}</p>
            <template v-else>
                <Callout v-if="shown.missingFonts.length > 0">
                    <p class="document-templates__warning">{{ t('settings.documents.templates.missingFonts', { fonts: shown.missingFonts.join(', ') }) }}</p>
                </Callout>
                <iframe class="document-templates__preview" :src="shown.url" :title="t('settings.documents.templates.previewTitle')" />
                <BaseButton variant="secondary" :href="shown.url" download="preview.pdf" data-turbo="false">{{ t('settings.documents.templates.downloadPreview') }}</BaseButton>
            </template>
        </BaseModal>
    </div>
</template>

<style scoped>
.document-templates { display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-3); }
.document-templates__intro, .document-templates__warning, .document-templates__loading { margin: 0; }
.document-templates__intro, .document-templates__loading { color: var(--color-muted); font-size: var(--font-size-md); }
.document-templates__list { align-self: stretch; margin: 0; padding: 0; list-style: none; }
.document-templates__row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-4); padding: var(--space-3) 0; border-top: 0.0625rem solid var(--color-border); }
.document-templates__name { margin: 0; font-weight: 600; }
.document-templates__state { margin: 0; color: var(--color-muted); font-size: var(--font-size-sm); }
.document-templates__actions { display: flex; flex-wrap: wrap; gap: var(--space-3); }
.document-templates__picker { display: none; }
.document-templates__preview { width: 100%; height: 60vh; margin: var(--space-3) 0; border: 0.0625rem solid var(--color-border); }
</style>
